<?php

namespace pixelwerft\traffic\migrations;

use craft\db\Migration;

/**
 * Traces of the reference codes in source notes, and per site whether a source note carries a visible and a hidden
 * reference.
 */
class m261212_000000_traces extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(Install::TRACES)) {
            Install::createTraces($this);
        }
        if (!$this->db->columnExists(Install::SITES, 'markRef')) {
            $this->addColumn(Install::SITES, 'markRef', $this->boolean()->notNull()->defaultValue(true));
        }
        if (!$this->db->columnExists(Install::SITES, 'markHidden')) {
            $this->addColumn(Install::SITES, 'markHidden', $this->boolean()->notNull()->defaultValue(true));
        }
        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(Install::TRACES);
        $this->dropColumn(Install::SITES, 'markRef');
        $this->dropColumn(Install::SITES, 'markHidden');
        return true;
    }
}
