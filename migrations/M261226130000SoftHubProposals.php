<?php

namespace app\migrations;

use app\migrations\arms\ArmsMigration;

/** Предложение и ручное решение отделены от действующих определений. */
final class M261226130000SoftHubProposals extends ArmsMigration
{
	/** На клиенте автор локальный, хаб знает только аутентифицированный источник. */
	public function up()
	{
		$this->createTable('soft_hub_proposals',[
			'proposal_id'=>$this->char(36)->notNull(),
			'source_uuid'=>$this->char(36)->notNull(),
			'payload'=>'LONGTEXT NOT NULL',
			'before'=>'LONGTEXT NOT NULL',
			'author'=>$this->string(128)->notNull(),
			'state'=>$this->string(16)->notNull(),
			'reviewer'=>$this->string(128),
			'reason'=>$this->text(),
			'accepted'=>$this->text()->notNull(),
			'created_at'=>$this->dateTime()->notNull(),
			'decided_at'=>$this->dateTime(),
			'published_number'=>$this->bigInteger(),
			'PRIMARY KEY (proposal_id)',
			'KEY idx_hub_proposals_state (state, created_at)',
		]);
	}

	/** Сохранить историю предложений. */
	public function down()
	{
		return false;
	}
}
