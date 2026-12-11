<?php

namespace pixelwerft\traffic\migrations;

use craft\db\Migration;

/**
 * The 403 switch of a rule becomes an answer (normal, block, notice, mark), and each site gets the texts of the notice
 * and the source note.
 */
class m261211_000001_rule_answers extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->columnExists(Install::RULES, 'answer')) {
            $this->addColumn(Install::RULES, 'answer', $this->string(16)->null());
            $this->update(Install::RULES, ['answer' => 'block'], ['block' => true], [], false);
            $this->update(Install::RULES, ['answer' => 'normal'], ['block' => false], [], false);
            $this->dropColumn(Install::RULES, 'block');
        }
        if (!$this->db->columnExists(Install::SITES, 'noticeText')) {
            $this->addColumn(Install::SITES, 'noticeText', $this->text()->null());
        }
        if (!$this->db->columnExists(Install::SITES, 'markText')) {
            $this->addColumn(Install::SITES, 'markText', $this->text()->null());
        }
        return true;
    }

    public function safeDown(): bool
    {
        echo "m261211_000001_rule_answers cannot be reverted.\n";
        return false;
    }
}
