<?php

namespace app\migrations;

use app\migrations\arms\ArmsMigration;

/** Последние абсолютные наблюдения на хабе и журнал доставки у клиента. */
final class M261226123000SoftHubObservations extends ArmsMigration
{
	/** Дамп не содержит ключей доступа или адресов хаба. */
	public function up()
	{
		$this->createTable('soft_hub_rates', [
			'source_uuid'=>$this->char(36)->notNull(),
			'scope'=>$this->string(32)->notNull(),
			'minute'=>$this->integer()->notNull(),
			'requests'=>$this->integer()->notNull(),
			'PRIMARY KEY (source_uuid, scope)',
		]);
		$this->createTable('soft_hub_batches', [
			'source_uuid'=>$this->char(36)->notNull(),
			'batch_id'=>$this->bigInteger()->notNull(),
			'digest'=>$this->char(64)->notNull(),
			'received_at'=>$this->dateTime()->notNull(),
			'PRIMARY KEY (source_uuid, batch_id)',
		]);
		$this->createTable('soft_hub_observations', [
			'source_uuid'=>$this->char(36)->notNull(),
			'fingerprint'=>$this->char(64)->notNull(),
			'name'=>$this->string(512)->notNull(),
			'publisher'=>$this->string(512)->notNull(),
			'version'=>$this->string(512),
			'count'=>$this->integer()->notNull(),
			'batch_id'=>$this->bigInteger()->notNull(),
			'known'=>$this->tinyInteger()->notNull(),
			'updated_at'=>$this->dateTime()->notNull(),
			'PRIMARY KEY (source_uuid, fingerprint)',
			'KEY idx_hub_unknown (known, fingerprint)',
		]);
		$this->createTable('soft_hub_push', [
			'hub_uuid'=>$this->char(36)->notNull(),
			'batch_id'=>$this->bigInteger()->notNull(),
			'pending'=>'LONGTEXT',
			'created_at'=>$this->dateTime()->notNull(),
			'acknowledged_at'=>$this->dateTime(),
			'last_error'=>$this->string(32),
			'failed_at'=>$this->dateTime(),
			'PRIMARY KEY (hub_uuid)',
		]);
		$this->createTable('soft_hub_sent', [
			'hub_uuid'=>$this->char(36)->notNull(),
			'fingerprint'=>$this->char(64)->notNull(),
			'count'=>$this->integer()->notNull(),
			'PRIMARY KEY (hub_uuid, fingerprint)',
		]);
	}

	/** Сброс последовательности пачек может привести к ошибочному подтверждению. */
	public function down()
	{
		return false;
	}
}
