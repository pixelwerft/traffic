<?php

namespace pixelwerft\traffic\migrations;

use craft\db\Migration;

/**
 * Exceptions: partners let through by a secret key in a request header or by IP address.
 */
class m261212_000001_exceptions extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(Install::EXCEPTIONS)) {
            Install::createExceptions($this);
        }
        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(Install::EXCEPTIONS);
        return true;
    }
}
