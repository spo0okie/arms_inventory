<?php

namespace app\migrations;

use app\migrations\arms\ArmsMigration;

/** Решения по установкам ПО и журналы изменений тегов, правил и решений. */
class M261213120000SoftTagDecisions extends ArmsMigration
{
	/** Создаёт журнал со стандартными полями ARMS и снимком предметных данных. */
	private function createJournal(string $table, array $fields): void
	{
		$this->createTable($table, [
			'id'=>$this->primaryKey(),
			'master_id'=>$this->integer()->notNull(),
			'updated_at'=>$this->timestamp()->null(),
			'updated_by'=>$this->string(32),
			'updated_comment'=>$this->string(),
			'changed_attributes'=>$this->text(),
		] + $fields);
		$this->createIndex('idx-'.$table.'-master', $table, ['master_id','updated_at']);
	}

	/** Сохраняет исходное состояние уже существующих тегов и правил. */
	public function up()
	{
		$this->addColumn('tags', 'status_set', $this->string(32));
		$this->addColumn('soft_version_tag_rules', 'updated_at', $this->timestamp()->null());
		$this->addColumn('soft_version_tag_rules', 'updated_by', $this->string(32));
		$fields = [
			'tag_id'=>$this->integer()->notNull(),
			'comp_id'=>$this->integer()->notNull(),
			'soft_id'=>$this->integer()->notNull(),
			'version'=>$this->string(512)->append('COLLATE utf8mb4_bin')->notNull(),
			'status'=>$this->string(32)->notNull(),
			'comment'=>$this->text(),
		];
		$this->createTable('soft_tag_decisions', [
			'id'=>$this->primaryKey(),
			'created_at'=>$this->timestamp()->null(),
			'updated_at'=>$this->timestamp()->null(),
			'updated_by'=>$this->string(32),
		] + $fields);
		$this->createIndex('uq-soft-tag-decision', 'soft_tag_decisions', ['tag_id','comp_id','soft_id','version'], true);
		$this->createIndex('idx-soft-tag-product', 'soft_tag_decisions', ['soft_id','comp_id']);
		$this->createJournal('soft_tag_decisions_history', $fields);
		$this->createJournal('tags_history', [
			'name'=>$this->string(32), 'slug'=>$this->string(48), 'color'=>$this->string(7),
			'description'=>$this->string(), 'links'=>$this->text(), 'archived'=>$this->boolean(),
			'inheritable'=>$this->boolean(), 'status_set'=>$this->string(32),
			'services_ids'=>$this->text(), 'orgStructs_ids'=>$this->text(),
		]);
		$this->createJournal('soft_version_tag_rules_history', [
			'tag_id'=>$this->integer(), 'format'=>$this->string(),
			'conditions'=>$this->text(), 'soft_ids'=>$this->text(),
		]);

		// Снимки датируем моментом включения журнала. Автор предыдущих правок неизвестен.
		$this->execute("INSERT INTO tags_history
			(master_id, name, slug, color, description, links, archived, inheritable, updated_at, updated_comment, services_ids, orgStructs_ids)
			SELECT id, name, slug, color, description, links, archived, inheritable, UTC_TIMESTAMP(), 'Начальное состояние',
			(SELECT GROUP_CONCAT(model_id ORDER BY model_id) FROM tags_links WHERE tag_id=tags.id AND model_class=:service),
			(SELECT GROUP_CONCAT(model_id ORDER BY model_id) FROM tags_links WHERE tag_id=tags.id AND model_class=:org)
			FROM tags", [':service'=>\app\models\Services::class, ':org'=>\app\models\OrgStruct::class]);
		$this->execute("INSERT INTO soft_version_tag_rules_history
			(master_id, tag_id, format, conditions, soft_ids, updated_at, updated_comment)
			SELECT id, tag_id, format, conditions,
			(SELECT GROUP_CONCAT(soft_id ORDER BY soft_id) FROM soft_version_tag_rule_products WHERE rule_id=r.id),
			UTC_TIMESTAMP(), 'Начальное состояние' FROM soft_version_tag_rules r");
	}

	/** Удаляет созданные журналы, решения и поля мастер-таблиц. */
	public function down()
	{
		foreach (['tags_history','soft_version_tag_rules_history','soft_tag_decisions_history','soft_tag_decisions'] as $table) {
			$this->dropTable($table);
		}
		$this->dropColumn('soft_version_tag_rules', 'updated_by');
		$this->dropColumn('soft_version_tag_rules', 'updated_at');
		$this->dropColumn('tags', 'status_set');
	}
}
