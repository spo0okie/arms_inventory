<?php

namespace app\migrations;

use app\migrations\arms\ArmsMigration;

/** Журнал применения отделён от принятой ревизии. */
final class M261226121000SoftHubImports extends ArmsMigration
{
	/** До приёмки хранит контрольные суммы и ожидаемые результаты пересканирования. */
	public function up()
	{
		$this->createTable('soft_hub_imports', [
			'plan_hash'=>$this->char(64)->notNull(),
			'revision'=>$this->char(64)->notNull(),
			'operator'=>$this->string(128)->notNull(),
			'backup_hash'=>$this->char(64)->notNull(),
			'created_at'=>$this->dateTime()->notNull(),
			'accepted_at'=>$this->dateTime(),
			'checks'=>'LONGTEXT NOT NULL',
			'PRIMARY KEY (plan_hash)',
		]);
	}

	/** Не удалять журнал автоматически. */
	public function down()
	{
		return false;
	}
}
