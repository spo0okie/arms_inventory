<?php

namespace app\migrations;

use app\migrations\arms\ArmsMigration;

class M261201120000LinkSoftVersionTagRulesToProducts extends ArmsMigration
{
	/** Переносит существующие привязки и сохраняет идентификаторы правил. */
	public function up()
	{
		$this->execute('CREATE TABLE IF NOT EXISTS soft_version_tag_rule_products (
			rule_id INT NOT NULL,
			soft_id INT NOT NULL,
			PRIMARY KEY (rule_id, soft_id),
			KEY `idx-version-rule-product` (soft_id),
			CONSTRAINT `fk-version-rule-product-rule` FOREIGN KEY (rule_id)
				REFERENCES soft_version_tag_rules (id) ON DELETE CASCADE,
			CONSTRAINT `fk-version-rule-product-soft` FOREIGN KEY (soft_id)
				REFERENCES soft (id) ON DELETE CASCADE
		) ENGINE=InnoDB');

		if ($this->db->schema->getTableSchema('soft_version_tag_rules', true)->getColumn('soft_id') === null) return;

		$this->execute('INSERT INTO soft_version_tag_rule_products (rule_id, soft_id)
			SELECT rule.id, rule.soft_id
			FROM soft_version_tag_rules rule
			INNER JOIN soft ON soft.id = rule.soft_id
			WHERE NOT EXISTS (
				SELECT 1 FROM soft_version_tag_rule_products link
				WHERE link.rule_id = rule.id AND link.soft_id = rule.soft_id
			)');
		$this->dropColumn('soft_version_tag_rules', 'soft_id');
	}

	/** Старый формат не позволяет сохранить несколько привязок одного правила. */
	public function down()
	{
		return false;
	}
}
