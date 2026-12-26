<?php

namespace app\migrations;

use app\migrations\arms\ArmsMigration;

/** Решения по паре относятся к конкретным определениям. Операции слияния не перезаписываются. */
final class M261226122000SoftHubMerges extends ArmsMigration
{
	/** Журнал не ссылается FK на удаляемые строки справочника. */
	public function up()
	{
		$this->createTable('soft_hub_pairs', [
			'uuid_a'=>$this->char(36)->notNull(),
			'uuid_b'=>$this->char(36)->notNull(),
			'signature'=>$this->char(64)->notNull(),
			'state'=>$this->string(16)->notNull(),
			'score'=>$this->integer(),
			'reason'=>$this->text()->notNull(),
			'author'=>$this->string(128)->notNull(),
			'created_at'=>$this->dateTime()->notNull(),
			'PRIMARY KEY (uuid_a, uuid_b, signature)',
			'CONSTRAINT chk_hub_pair_order CHECK (uuid_a < uuid_b)',
		]);
		$this->createTable('soft_hub_merges', [
			'source_uuid'=>$this->char(36)->notNull(),
			'seq'=>$this->bigInteger()->notNull(),
			'old_uuid'=>$this->char(36)->notNull(),
			'new_uuid'=>$this->char(36)->notNull(),
			'created_at'=>$this->dateTime()->notNull(),
			'author'=>$this->string(128)->notNull(),
			'local_data'=>'LONGTEXT NOT NULL',
			'PRIMARY KEY (source_uuid, seq)',
			'UNIQUE KEY uq_hub_merge_source (source_uuid, old_uuid)',
			'CONSTRAINT chk_hub_merge CHECK (seq > 0 AND old_uuid <> new_uuid)',
		]);
	}

	/** Журнал необходим для следующих публикаций. */
	public function down()
	{
		return false;
	}
}
