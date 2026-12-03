<?php

namespace pixelwerft\traffic\migrations;

use craft\db\Migration;
use craft\db\Table;

/**
 * Three tables:
 *
 * - `traffic_ai_daily`: one row per day, site and combination of kind, category, agent, path and status code, with
 *   counters. No IP addresses, no user agents beyond the name of the bot, no cookies.
 * - `traffic_ai_rules`: the AI rules per site (robots.txt and 403, per category and per bot).
 * - `traffic_sites`: per site, whether the plugin serves robots.txt and the text it starts with.
 */
class Install extends Migration
{
    public const DAILY = '{{%traffic_ai_daily}}';
    public const RULES = '{{%traffic_ai_rules}}';
    public const SITES = '{{%traffic_sites}}';

    public function safeUp(): bool
    {
        $this->createTable(self::DAILY, [
            'id' => $this->primaryKey(),
            'date' => $this->date()->notNull(),
            'siteId' => $this->integer()->notNull(),
            'kind' => $this->string(16)->notNull(),
            'category' => $this->string(16)->notNull(),
            'agent' => $this->string(64)->notNull(),
            'path' => $this->string(255)->notNull(),
            'statusCode' => $this->smallInteger()->notNull()->defaultValue(0),
            'dimHash' => $this->char(32)->notNull(),
            'hits' => $this->integer()->notNull()->defaultValue(0),
            'disallowedHits' => $this->integer()->notNull()->defaultValue(0),
            'blockedHits' => $this->integer()->notNull()->defaultValue(0),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);
        $this->createIndex(null, self::DAILY, ['date', 'siteId', 'dimHash'], true);
        $this->createIndex(null, self::DAILY, ['siteId', 'date']);
        $this->createIndex(null, self::DAILY, ['siteId', 'path']);
        $this->addForeignKey(null, self::DAILY, ['siteId'], Table::SITES, ['id'], 'CASCADE');

        $this->createTable(self::RULES, [
            'id' => $this->primaryKey(),
            'siteId' => $this->integer()->notNull(),
            'ruleKey' => $this->string(80)->notNull(),
            // null: as the category says (bots) or off (categories)
            'robots' => $this->boolean()->null(),
            'block' => $this->boolean()->null(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);
        $this->createIndex(null, self::RULES, ['siteId', 'ruleKey'], true);
        $this->addForeignKey(null, self::RULES, ['siteId'], Table::SITES, ['id'], 'CASCADE');

        $this->createTable(self::SITES, [
            'id' => $this->primaryKey(),
            'siteId' => $this->integer()->notNull(),
            'serveRobots' => $this->boolean()->notNull()->defaultValue(false),
            'robotsBase' => $this->text()->null(),
            'imprintUrl' => $this->string(255)->null(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);
        $this->createIndex(null, self::SITES, ['siteId'], true);
        $this->addForeignKey(null, self::SITES, ['siteId'], Table::SITES, ['id'], 'CASCADE');

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(self::DAILY);
        $this->dropTableIfExists(self::RULES);
        $this->dropTableIfExists(self::SITES);
        return true;
    }
}
