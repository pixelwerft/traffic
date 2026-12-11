<?php

namespace pixelwerft\traffic\migrations;

use craft\db\Migration;

/**
 * Adds the hourly counters of AI bots (time of day on the «AI» page). They start with this update; earlier requests
 * are counted per day only.
 */
class m261211_000000_ai_hourly extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(Install::HOURLY)) {
            Install::createHourly($this);
        }
        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(Install::HOURLY);
        return true;
    }
}
