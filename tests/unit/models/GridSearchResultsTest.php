<?php

namespace tests\unit\models;

use app\generation\ModelFactory;
use app\models\Comps;
use app\models\CompsSearch;
use app\models\LicGroups;
use app\models\LicGroupsSearch;
use app\models\Materials;
use app\models\MaterialsSearch;
use app\models\MaterialsUsages;
use app\models\Soft;
use Codeception\Test\Unit;
use Yii;
use yii\db\Transaction;

/** Проверяет результат поиска на реальных связях, включая счётчики и границы страниц. */
class GridSearchResultsTest extends Unit
{
	private Transaction $transaction;

	/** Изолируем записи фабрики от остальных проверок. */
	protected function _before(): void
	{
		$this->transaction=Yii::$app->db->beginTransaction();
	}

	/** Откатываем также связи и историю, созданные при сохранении моделей. */
	protected function _after(): void
	{
		$this->transaction->rollBack();
	}

	/** Одна группа с двумя продуктами занимает ровно одно место на странице. */
	public function testLicenseGroupPages(): void
	{
		$first=ModelFactory::create(Soft::class,['empty'=>true]);
		$second=ModelFactory::create(Soft::class,['empty'=>true]);
		$prefix=uniqid('group');
		$ids=[];
		// Общий продукт есть у двух групп. У двух последних совпадают описания на границе страниц.
		foreach ([[$first->id,$second->id],[$first->id],[]] as $i=>$products) {
			$ids[]=ModelFactory::create(LicGroups::class,[
				'empty'=>true,'overrides'=>['descr'=>$prefix.($i?'B':'A'),'soft_ids'=>$products],
			])->id;
		}

		$search=new LicGroupsSearch();
		$filter=['descr'=>$prefix];
		$provider=$search->search([$search->formName()=>$filter]);
		$provider->pagination->pageSize=2;
		$this->assertSame(3,$provider->totalCount);
		$this->assertEquals([$ids[0],$ids[1]],$provider->keys);
		$provider->pagination->setPage(1);
		$provider->refresh();
		$this->assertEquals([$ids[2]],$provider->keys);
		$provider->sort->setAttributeOrders(['descr'=>SORT_DESC]);
		$provider->pagination->setPage(0);
		$provider->refresh();
		$this->assertEquals([$ids[1],$ids[2]],$provider->keys);

		// Фильтр по одному продукту не должен обрезать список ПО самой группы.
		$provider=(new LicGroupsSearch())->search([$search->formName()=>$filter+['soft_ids'=>$first->id]]);
		$this->assertSame(2,$provider->totalCount);
		$this->assertEquals([$ids[0],$ids[1]],$provider->keys);
		$this->assertEqualsCanonicalizing([$first->id,$second->id],array_column($provider->models[0]->soft,'id'));
	}

	/** При ошибке общего фильтра счётчик по-прежнему относится к ОС, включая ОС без оборудования. */
	public function testInvalidComputerFilter(): void
	{
		$comp=ModelFactory::create(Comps::class,['empty'=>true,'overrides'=>[
			'arm_id'=>null,'soft_ids'=>[
				ModelFactory::create(Soft::class,['empty'=>true])->id,
				ModelFactory::create(Soft::class,['empty'=>true])->id,
			],
		]]);
		$other=ModelFactory::create(Comps::class,['empty'=>true,'overrides'=>['archived'=>1]]);
		// Включаем архив явно для проверки полного каталога. Ошибка поля не меняет режим.
		$search=new CompsSearch(['archived'=>true]);
		$provider=$search->search([$search->formName()=>['domain_id'=>'invalid']]);
		$this->assertTrue($search->hasErrors('domain_id'));
		$this->assertSame((int)Comps::find()->count(),$provider->totalCount);
		$active=(new CompsSearch(['archived'=>false]))->search([$search->formName()=>['domain_id'=>'invalid']]);
		$this->assertFalse($active->query->andWhere(['comps.id'=>$other->id])->exists());

		// Проверяем LIMIT на двух созданных ОС независимо от состава демонстрационной БД.
		$provider->query->andWhere(['comps.id'=>[$comp->id,$other->id]])->orderBy('comps.id');
		$provider->pagination->pageSize=1;
		$provider->refresh();
		$this->assertEquals([$comp->id],$provider->keys);
		$provider->pagination->setPage(1);
		$provider->refresh();
		$this->assertEquals([$other->id],$provider->keys);
	}

	/** Некорректный параметр карточки ПО или сегмента не открывает полный список ОС. */
	public function testInvalidComputerScope(): void
	{
		$product=ModelFactory::create(Soft::class,['empty'=>true]);
		foreach ([['linkedSoft_ids'=>$product->id,'domain_id'=>'invalid'],['segmentId'=>'invalid'],['segmentName'=>['DMZ']]] as $params) {
			$search=new CompsSearch();
			$provider=$search->search([$search->formName()=>$params]);
			$this->assertTrue($search->hasErrors());
			$this->assertSame(0,$provider->totalCount);
			$this->assertSame([],$provider->keys);
		}
	}

	/** Партия без перемещений видна до полного расхода, затем только при явном пороге 0. */
	public function testMaterialRestWithoutTransfers(): void
	{
		$batch=ModelFactory::create(Materials::class,['empty'=>true,'overrides'=>['count'=>3]]);
		$search=new MaterialsSearch();
		$filter=['id'=>$batch->id];
		$this->assertEquals([$batch->id],$search->search([$search->formName()=>$filter])->keys);

		// Для отсутствующей второй коллекции SQL должен подставить ноль.
		ModelFactory::create(MaterialsUsages::class,[
			'empty'=>true,'overrides'=>['materials_id'=>$batch->id,'count'=>3],
		]);
		$this->assertSame([],(new MaterialsSearch())->search([$search->formName()=>$filter])->keys);
		$this->assertEquals([$batch->id],(new MaterialsSearch())->search([$search->formName()=>$filter+['rest'=>'0']])->keys);
	}

	/** Перемещения и расходы со склада должны попасть в остаток по одному разу. */
	public function testMaterialRest(): void
	{
		$batch=ModelFactory::create(Materials::class,['empty'=>true,'overrides'=>['count'=>20]]);
		foreach ([2,3] as $count) {
			ModelFactory::create(Materials::class,[
				'empty'=>true,'overrides'=>['parent_id'=>$batch->id,'count'=>$count],
			]);
		}
		// Два одинаковых расхода также защищают от ошибочного SUM(DISTINCT count).
		foreach ([2,4,4] as $count) {
			ModelFactory::create(MaterialsUsages::class,[
				'empty'=>true,'overrides'=>['materials_id'=>$batch->id,'count'=>$count],
			]);
		}
		$this->assertEquals(5,Materials::findOne($batch->id)->rest);
		foreach ([5=>[$batch->id],6=>[]] as $threshold=>$expected) {
			$search=new MaterialsSearch();
			$provider=$search->search([$search->formName()=>['id'=>$batch->id,'rest'=>$threshold]]);
			$this->assertSame(count($expected),$provider->totalCount);
			$this->assertEquals($expected,$provider->keys);
		}
	}
}
