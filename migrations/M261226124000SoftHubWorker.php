<?php

namespace app\migrations;

use app\migrations\arms\ArmsMigration;

/** Одна задача на имя и издателя, история хранит результаты обоих профилей. */
final class M261226124000SoftHubWorker extends ArmsMigration
{
	/** Отдельно от каталога и публикаций. */
	public function up()
	{
		$this->createTable('soft_hub_jobs', [
			'job_hash'=>$this->char(64)->notNull(),
			'input'=>'LONGTEXT NOT NULL',
			'state'=>$this->string(12)->notNull()->defaultValue('pending'),
			'stage'=>$this->string(24)->notNull()->defaultValue('collected'),
			'profile'=>$this->string(12)->notNull()->defaultValue('basic'),
			'attempts'=>$this->integer()->notNull()->defaultValue(0),
			'version'=>$this->integer()->notNull()->defaultValue(1),
			'context'=>'LONGTEXT',
			'result'=>'LONGTEXT',
			'history'=>'LONGTEXT',
			'note'=>$this->text(),
			'updated_at'=>$this->dateTime()->notNull(),
			'PRIMARY KEY (job_hash)',
			'KEY ix_soft_hub_work (state, updated_at, job_hash)',
		]);
	}

	/** Сохраняем решения и результаты оплаченных запросов. */
	public function down()
	{
		return false;
	}
}
