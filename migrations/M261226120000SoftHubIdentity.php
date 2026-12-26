<?php

namespace app\migrations;

use app\migrations\arms\ArmsMigration;

/** Дамп и миграция не назначают ни UUID инсталляции, ни владельца старых карточек. */
final class M261226120000SoftHubIdentity extends ArmsMigration
{
	/** Реестр хранится отдельно от локальных полей и старого REST API. */
	public function up()
	{
		$this->createTable('soft_hub_installations', [
			'id' => $this->tinyInteger()->notNull(),
			'uuid' => $this->char(36)->notNull(),
			'hub_uuid' => $this->char(36),
			'revision' => $this->char(64),
			'PRIMARY KEY (id)',
			'CONSTRAINT chk_soft_hub_installations CHECK (id = 1)',
		]);
		$this->createTable('soft_hub_bindings', [
			'uuid' => $this->char(36)->notNull(),
			'owner_uuid' => $this->char(36)->notNull(),
			'soft_id' => $this->integer(),
			'manufacturer_id' => $this->integer(),
			'PRIMARY KEY (uuid)',
			'UNIQUE KEY uq_hub_soft (soft_id)',
			'UNIQUE KEY uq_hub_vendor (manufacturer_id)',
			'CONSTRAINT chk_soft_hub_bindings CHECK ((soft_id IS NULL) <> (manufacturer_id IS NULL))',
			'CONSTRAINT fk_hub_soft FOREIGN KEY (soft_id) REFERENCES soft(id)',
			'CONSTRAINT fk_hub_vendor FOREIGN KEY (manufacturer_id) REFERENCES manufacturers(id)',
		]);
	}

	/** UUID и позицию синхронизации восстанавливают только из резервной копии. */
	public function down()
	{
		return false;
	}
}
