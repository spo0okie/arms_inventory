<?php

namespace app\migrations;

use app\migrations\arms\ArmsMigration;

/** Добавляет признак наследования тега дочерними объектами. */
class M261201121000AddInheritableToTags extends ArmsMigration
{
	/** Существующие теги по умолчанию остаются ненаследуемыми. */
	public function up()
	{
		$this->addColumnIfNotExists('tags', 'inheritable',
			$this->boolean()->notNull()->defaultValue(0)->comment('Наследование дочерними объектами'));
	}

	/** Удаляет признак наследования при откате. */
	public function down()
	{
		$this->dropColumnIfExists('tags', 'inheritable');
	}
}
