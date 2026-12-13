<?php

namespace tests\unit\models;

use app\generation\ModelFactory;
use app\models\MaterialsTypes;
use app\models\MaterialsTypesSearch;
use Codeception\Test\Unit;
use Yii;

/** Проверяет фильтр по комментарию в списке категорий материалов. */
class MaterialsTypesSearchTest extends Unit
{
	/** Подстрока должна найти категорию при подсчёте строк и при загрузке страницы. */
	public function testCommentFilter(): void
	{
		$transaction=Yii::$app->db->beginTransaction();
		try {
			// Уникальная подстрока изолирует выборку от остальных категорий в тестовой БД.
			$term=uniqid('category');
			$category=ModelFactory::create(MaterialsTypes::class,[
				'empty'=>true,
				'overrides'=>['comment'=>"До $term после"],
			]);
			$search=new MaterialsTypesSearch();
			$provider=$search->search([$search->formName()=>['comment'=>$term]]);
			$this->assertSame(1,$provider->getTotalCount());
			$this->assertEquals([$category->id],$provider->getKeys());
		} finally {
			$transaction->rollBack();
		}
	}
}
