<?php

namespace app\migrations;

use app\migrations\arms\ArmsMigration;

/** Добавляет внешние ссылки к тегам. */
class M261201122000AddLinksToTags extends ArmsMigration
{
	/** Добавляет необязательное поле для списка ссылок. */
	public function up()
	{
		$this->addColumnIfNotExists('tags', 'links', $this->text());
	}

	/** Удаляет поле ссылок при откате. */
	public function down()
	{
		$this->dropColumnIfExists('tags', 'links');
	}
}
