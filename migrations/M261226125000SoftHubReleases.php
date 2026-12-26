<?php

namespace app\migrations;

use app\migrations\arms\ArmsMigration;

/** Одна строка на завершённый выпуск. На клиенте хранится полученная версия и локальная карта. */
final class M261226125000SoftHubReleases extends ArmsMigration
{
	/** Позиция слияний отделена от версии самих определений. */
	public function up()
	{
		$this->createTable('soft_hub_releases',[
			'number'=>$this->bigInteger()->notNull(),
			'hub_uuid'=>$this->char(36)->notNull(),
			'revision'=>$this->char(64)->notNull(),
			'merge_seq'=>$this->bigInteger()->notNull(),
			'created_at'=>$this->dateTime()->notNull(),
			'payload'=>'LONGTEXT NOT NULL',
			'changes'=>'LONGTEXT NOT NULL',
			'checks'=>'LONGTEXT',
			'verified_at'=>$this->dateTime(),
			'PRIMARY KEY (number)',
			'KEY idx_hub_revision (revision)',
		]);
		$this->createTable('soft_hub_errors', [
			'id'=>$this->primaryKey(),
			'stage'=>$this->string(32)->notNull(),
			'created_at'=>$this->dateTime()->notNull(),
			'detail'=>$this->text()->notNull(),
		]);
	}

	/** Сохранить журнал для ручного восстановления. */
	public function down()
	{
		return false;
	}
}
