<?php

namespace pixelwerft\traffic\migrations;

use craft\db\Migration;
use craft\db\Query;

/**
 * One reference per installation instead of one per bot and page, and exceptions for the whole installation instead
 * of one site. Converts the tables of a development version; a new install already has the final shape.
 */
class m261213_000000_per_installation extends Migration
{
    public function safeUp(): bool
    {
        // Traces: the code is gone, a trace is one bot on one page of a site (that was unique before as well)
        if ($this->db->columnExists(Install::TRACES, 'code')) {
            $this->dropIndexIfExists(Install::TRACES, ['code'], true);
            $this->dropColumn(Install::TRACES, 'code');
            $this->createIndex(null, Install::TRACES, ['siteId', 'agent', 'path'], true);
        }

        // Exceptions: one list for all sites; the same key or address on several sites becomes one exception
        if ($this->db->columnExists(Install::EXCEPTIONS, 'siteId')) {
            $rows = (new Query())
                ->select(['id', 'kind', 'value', 'lastDate', 'hits'])
                ->from(Install::EXCEPTIONS)
                ->orderBy(['id' => SORT_ASC])
                ->all($this->db);
            $keep = [];
            foreach ($rows as $row) {
                $sig = $row['kind'] . '|' . $row['value'];
                if (!isset($keep[$sig])) {
                    $keep[$sig] = $row;
                    continue;
                }
                $first = &$keep[$sig];
                $first['hits'] = (int)$first['hits'] + (int)$row['hits'];
                if ($row['lastDate'] !== null && ($first['lastDate'] === null || $row['lastDate'] > $first['lastDate'])) {
                    $first['lastDate'] = $row['lastDate'];
                }
                unset($first);
                $this->delete(Install::EXCEPTIONS, ['id' => $row['id']]);
            }
            foreach ($keep as $row) {
                $this->update(Install::EXCEPTIONS, ['hits' => (int)$row['hits'], 'lastDate' => $row['lastDate']], ['id' => $row['id']], [], false);
            }
            $this->dropForeignKeyIfExists(Install::EXCEPTIONS, ['siteId']);
            $this->dropIndexIfExists(Install::EXCEPTIONS, ['siteId']);
            $this->dropColumn(Install::EXCEPTIONS, 'siteId');
        }
        return true;
    }

    public function safeDown(): bool
    {
        echo "m261213_000000_per_installation cannot be reverted.\n";
        return false;
    }
}
