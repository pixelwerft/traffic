<?php

namespace pixelwerft\traffic\migrations;

use craft\db\Migration;
use craft\db\Table;

/**
 * Six tables:
 *
 * - `traffic_ai_daily`: one row per day, site and combination of kind, category, agent, path and status code, with
 *   counters. No IP addresses, no user agents beyond the name of the bot, no cookies.
 * - `traffic_ai_hourly`: requests of AI bots per hour, site and bot, without paths – for the time of day.
 * - `traffic_ai_rules`: the AI rules per site (robots.txt and the answer – normal, 403, notice, source note – per
 *   category and per bot).
 * - `traffic_ai_traces`: the reference codes given to bots in a source note, with bot, page and dates – to find out
 *   where a copy came from.
 * - `traffic_ai_exceptions`: partners let through whatever the rules say – by a secret key in a request header or by
 *   IP address.
 * - `traffic_sites`: per site, whether the plugin serves robots.txt and the text it starts with, and the texts of the
 *   notice and the source note.
 */
class Install extends Migration
{
    public const DAILY = '{{%traffic_ai_daily}}';
    public const HOURLY = '{{%traffic_ai_hourly}}';
    public const RULES = '{{%traffic_ai_rules}}';
    public const TRACES = '{{%traffic_ai_traces}}';
    public const EXCEPTIONS = '{{%traffic_ai_exceptions}}';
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

        self::createHourly($this);
        self::createTraces($this);
        self::createExceptions($this);

        $this->createTable(self::RULES, [
            'id' => $this->primaryKey(),
            'siteId' => $this->integer()->notNull(),
            'ruleKey' => $this->string(80)->notNull(),
            // null: as the category says (bots) or off (categories)
            'robots' => $this->boolean()->null(),
            // normal, block, notice, mark; null: as the category says (bots) or normal (categories)
            'answer' => $this->string(16)->null(),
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
            'noticeText' => $this->text()->null(),
            'markText' => $this->text()->null(),
            'markRef' => $this->boolean()->notNull()->defaultValue(true),
            'markHidden' => $this->boolean()->notNull()->defaultValue(true),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);
        $this->createIndex(null, self::SITES, ['siteId'], true);
        $this->addForeignKey(null, self::SITES, ['siteId'], Table::SITES, ['id'], 'CASCADE');

        return true;
    }

    /**
     * Shared with the migration that adds the table to existing installs.
     */
    public static function createHourly(Migration $migration): void
    {
        $migration->createTable(self::HOURLY, [
            'id' => $migration->primaryKey(),
            'date' => $migration->date()->notNull(),
            'hour' => $migration->smallInteger()->notNull(),
            'siteId' => $migration->integer()->notNull(),
            'category' => $migration->string(16)->notNull(),
            'agent' => $migration->string(64)->notNull(),
            'hits' => $migration->integer()->notNull()->defaultValue(0),
            'blockedHits' => $migration->integer()->notNull()->defaultValue(0),
            'dateCreated' => $migration->dateTime()->notNull(),
            'dateUpdated' => $migration->dateTime()->notNull(),
            'uid' => $migration->uid(),
        ]);
        $migration->createIndex(null, self::HOURLY, ['siteId', 'date', 'hour', 'agent'], true);
        $migration->createIndex(null, self::HOURLY, ['date']);
        $migration->addForeignKey(null, self::HOURLY, ['siteId'], Table::SITES, ['id'], 'CASCADE');
    }

    public static function createTraces(Migration $migration): void
    {
        $migration->createTable(self::TRACES, [
            'id' => $migration->primaryKey(),
            'code' => $migration->char(9)->notNull(),
            'siteId' => $migration->integer()->notNull(),
            'agent' => $migration->string(64)->notNull(),
            'path' => $migration->string(255)->notNull(),
            'firstDate' => $migration->date()->notNull(),
            'lastDate' => $migration->date()->notNull(),
            'hits' => $migration->integer()->notNull()->defaultValue(0),
            'dateCreated' => $migration->dateTime()->notNull(),
            'dateUpdated' => $migration->dateTime()->notNull(),
            'uid' => $migration->uid(),
        ]);
        $migration->createIndex(null, self::TRACES, ['code'], true);
        $migration->createIndex(null, self::TRACES, ['siteId', 'lastDate']);
        $migration->addForeignKey(null, self::TRACES, ['siteId'], Table::SITES, ['id'], 'CASCADE');
    }

    public static function createExceptions(Migration $migration): void
    {
        $migration->createTable(self::EXCEPTIONS, [
            'id' => $migration->primaryKey(),
            'siteId' => $migration->integer()->notNull(),
            'name' => $migration->string(64)->notNull(),
            'kind' => $migration->string(8)->notNull(),
            'value' => $migration->string(64)->notNull(),
            'lastDate' => $migration->date()->null(),
            'hits' => $migration->integer()->notNull()->defaultValue(0),
            'dateCreated' => $migration->dateTime()->notNull(),
            'dateUpdated' => $migration->dateTime()->notNull(),
            'uid' => $migration->uid(),
        ]);
        $migration->createIndex(null, self::EXCEPTIONS, ['siteId']);
        $migration->addForeignKey(null, self::EXCEPTIONS, ['siteId'], Table::SITES, ['id'], 'CASCADE');
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(self::EXCEPTIONS);
        $this->dropTableIfExists(self::TRACES);
        $this->dropTableIfExists(self::HOURLY);
        $this->dropTableIfExists(self::DAILY);
        $this->dropTableIfExists(self::RULES);
        $this->dropTableIfExists(self::SITES);
        return true;
    }
}
