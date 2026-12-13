<?php

namespace tests\unit\components;

use app\components\DynaGridWidget;
use app\helpers\ModelHelper;
use app\helpers\StringHelper;
use Codeception\Test\Unit;

/** Проверяет доступ к сохранённым раскладкам после перехода на общий список. */
class IndexGridTest extends Unit
{
	/** Поиск и шаблон должны использовать один ID, а вкладки — свои настройки. */
	public function testVisibleAttributesUseIndexLayout(): void
	{
		$cache=DynaGridWidget::$visibleColumnsCache;
		$instance=DynaGridWidget::$instance;
		try {
			foreach (ModelHelper::getModelClasses() as $class) {
				$index=StringHelper::class2Id($class).'-index';
				$this->assertSame($class::$indexGridId??$index,DynaGridWidget::resolveGridId($class),$class);
				if (!isset($class::$indexGridId)) continue;

				$model=new $class();
				$field=array_key_first($model->attributeData());
				// Только под прежним ID есть видимая колонка. Kartik хранит CRC32 её атрибута.
				$tab=$index.'-tab';
				DynaGridWidget::$visibleColumnsCache=[
					$index=>[],
					$class::$indexGridId=>[hash('crc32',$field)],
					$tab=>[],
				];
				$this->assertSame([$field],DynaGridWidget::fetchVisibleAttributes($model,$index),$class);
				$this->assertSame([],DynaGridWidget::fetchVisibleAttributes($model,$tab),$class);
			}
		} finally {
			DynaGridWidget::$visibleColumnsCache=$cache;
			DynaGridWidget::$instance=$instance;
		}
	}
}
