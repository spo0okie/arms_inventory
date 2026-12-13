<?php

namespace tests\unit\models;

use app\generation\ModelFactory;
use app\models\base\ArmsModel;
use app\models\Comps;
use app\models\CompsSearch;
use app\models\LicItems;
use app\models\MaintenanceJobs;
use app\models\MaintenanceReqs;
use app\models\NetDomains;
use app\models\NetVlans;
use app\models\NetVlansSearch;
use app\models\Networks;
use app\models\Segments;
use app\models\Services;
use app\models\TechModels;
use app\models\Techs;
use app\models\TechsSearch;
use app\models\TechStates;
use app\models\TechTypes;
use app\tests\_support\GridQueryCountTrait;
use Codeception\Test\Unit;
use Yii;
use yii\db\Transaction;

/** Проверяет выборку строк и стоимость чтения видимых полей после подготовки страницы. */
class GridDirectRelationsTest extends Unit
{
	use GridQueryCountTrait;

	private Transaction $transaction;

	/** Все связи создаются фабрикой внутри одной транзакции. */
	protected function _before(): void
	{
		$this->transaction=Yii::$app->db->beginTransaction();
	}

	/** Сбрасываем и счётчики, вычисленные до отката временных записей. */
	protected function _after(): void
	{
		$this->transaction->rollBack();
		ArmsModel::flushCountsCaches();
	}

	/** Генерируем обязательные поля, явно задаём только данные проверяемого сценария. */
	private function createRow(string $class,array $fields=[]): ArmsModel
	{
		return ModelFactory::create($class,['empty'=>true,'overrides'=>$fields]);
	}

	/** Как в DynaGrid, вызываем обработчики только у видимых колонок и в порядке раскладки. */
	private function prepare(array $columns,array $rows,array $visible): void
	{
		foreach ($visible as $key) {
			if (isset($columns[$key]['preparePage'])) $columns[$key]['preparePage']($rows);
		}
	}

	/** При скрытых колонках обслуживания и лицензий их коллекции не нужны даже первой строке. */
	public function testHiddenCompColumns(): void
	{
		$service=$this->createRow(Services::class);
		$comp=$this->createRow(Comps::class,['archived'=>0,'services_ids'=>[$service->id]]);
		$provider=(new CompsSearch())->search([]);
		$provider->query->andWhere(['comps.id'=>$comp->id]);
		$row=$provider->models[0];
		$this->prepare(require Yii::getAlias('@app/views/comps/columns.php'),[$row],['name']);
		foreach (['maintenanceReqs','maintenanceJobs','licItems','licKeys','licGroups'] as $relation) {
			$this->assertFalse($row->isRelationPopulated($relation),$relation);
		}
		$this->assertFalse($row->services[0]->isRelationPopulated('maintenanceReqs'));
	}

	/** Две колонки разделяют задания, в том числе при показе таблицы без CompsSearch. */
	public function testMaintenanceColumns(): void
	{
		$req=$this->createRow(MaintenanceReqs::class,['spread_comps'=>1,'archived'=>0]);
		$root=$this->createRow(Services::class,['maintenance_reqs_ids'=>[$req->id]]);
		$service=$this->createRow(Services::class,['parent_id'=>$root->id]);
		// Унаследованное задание выполняет более общее требование через две связи включения.
		$middle=$this->createRow(MaintenanceReqs::class,['includes_ids'=>[$req->id]]);
		$full=$this->createRow(MaintenanceReqs::class,['includes_ids'=>[$middle->id]]);
		$parent=$this->createRow(MaintenanceJobs::class,['reqs_ids'=>[$full->id]]);
		$job=$this->createRow(MaintenanceJobs::class,['parent_id'=>$parent->id]);
		$comp=$this->createRow(Comps::class,['services_ids'=>[$service->id],'maintenance_jobs_ids'=>[$job->id]]);
		$columns=require Yii::getAlias('@app/views/comps/columns.php');
		foreach ([['maintenanceJobs','effectiveMaintenanceReqs'],['effectiveMaintenanceReqs','maintenanceJobs']] as [$first,$next]) {
			$row=Comps::findOne($comp->id);
			$this->prepare($columns,[$row],[$first]);
			$this->assertTrue($row->isRelationPopulated('maintenanceJobs'),$first);
			$loaded=$row->maintenanceJobs;
			$this->prepare($columns,[$row],[$next]);
			$this->assertSame($loaded,$row->maintenanceJobs);
			// Шаблон требования проверяет, удовлетворяет ли ему задание с учётом обоих родителей.
			$this->assertSame(0,$this->queryCount(function () use ($row,$req) {
				$effective=$row->effectiveMaintenanceReqs;
				$this->assertEquals([$req->id],array_column($effective,'id'));
				$this->assertTrue($row->maintenanceJobs[0]->satisfiesReq($effective[0]));
			}));
		}
	}

	/** В лицензиях ссылка на закупку использует описание её группы, в том числе при пустых соседних строках. */
	public function testLicenseQueries(): void
	{
		$item=$this->createRow(LicItems::class);
		$ids=[];
		for ($i=0;$i<10;$i++) {
			$ids[]=$this->createRow(Comps::class,['lic_items_ids'=>$i%2 ? [] : [$item->id]])->id;
		}
		$columns=require Yii::getAlias('@app/views/comps/columns.php');
		$counts=[];
		foreach ([1,10] as $size) {
			$rows=Comps::find()->where(['id'=>array_slice($ids,0,$size)])->orderBy('id')->all();
			$counts[]=$this->queryCount(fn()=>$this->prepare($columns,$rows,['lics']));
			$this->assertSame(0,$this->queryCount(function () use ($rows,$item) {
				foreach ($rows as $i=>$row) {
					$this->assertSame([],$row->licGroups);
					$this->assertSame([],$row->licKeys);
					if ($i%2) $this->assertSame([],$row->licItems);
					else $this->assertEquals($item->lic_group_id,$row->licItems[0]->licGroup->id);
				}
			}));
		}
		$this->assertGreaterThan(0,$counts[0]);
		$this->assertSame($counts[0],$counts[1]);
	}

	/** Смешанная таблица сервиса использует разные таблицы связей для ОС и оборудования. */
	public function testMixedServiceRows(): void
	{
		$first=$this->createRow(LicItems::class);
		$second=$this->createRow(LicItems::class);
		// В двух выборках один сервис представлен разными экземплярами с одним ID.
		$req=$this->createRow(MaintenanceReqs::class,['spread_comps'=>1,'spread_techs'=>1,'archived'=>0]);
		$service=$this->createRow(Services::class,['maintenance_reqs_ids'=>[$req->id]]);
		$comp=$this->createRow(Comps::class,['lic_items_ids'=>[$first->id],'services_ids'=>[$service->id]]);
		$tech=$this->createRow(Techs::class,['lic_items_ids'=>[$second->id],'services_ids'=>[$service->id]]);
		$columns=require Yii::getAlias('@app/views/comps/columns.php');
		foreach ([true,false] as $reverse) {
			$rows=[
				Comps::find()->where(['id'=>$comp->id])->with('services.maintenanceReqs')->one(),
				Techs::findOne($tech->id),
			];
			$this->prepare($columns,$reverse ? array_reverse($rows) : $rows,['lics','maintenanceJobs','effectiveMaintenanceReqs']);
			$this->assertSame(0,$this->queryCount(function () use ($rows,$first,$second,$req) {
				$this->assertEquals([$first->id],array_column($rows[0]->licItems,'id'));
				$this->assertEquals([$second->id],array_column($rows[1]->licItems,'id'));
				foreach ($rows as $row) {
					$this->assertSame([],$row->maintenanceJobs);
					$this->assertEquals([$req->id],array_column($row->effectiveMaintenanceReqs,'id'));
				}
			}));
		}
	}

	/** Запрос оборудования не подгружает коллекции скрытых колонок заранее. */
	public function testHiddenTechColumns(): void
	{
		$tech=$this->createRow(Techs::class);
		$provider=(new TechsSearch())->search(['TechsSearch'=>['ids'=>[$tech->id]]]);
		$row=$provider->models[0];
		foreach (['maintenanceReqs','maintenanceJobs','licItems','licKeys','licGroups'] as $relation) {
			$this->assertFalse($row->isRelationPopulated($relation),$relation);
		}
	}

	/** Две совпавшие сети не занимают два места. Фильтр одной сети не обрезает список связей. */
	public function testVlanPagesAndNetworks(): void
	{
		$domain=$this->createRow(NetDomains::class);
		$segment=$this->createRow(Segments::class);
		$prefix=uniqid('network');
		$ids=[];
		foreach ([1,2] as $number) {
			$vlan=$this->createRow(NetVlans::class,['domain_id'=>$domain->id,'vlan'=>$number]);
			$ids[]=$vlan->id;
			foreach (range(0,2-$number) as $i) {
				$this->createRow(Networks::class,['vlan_id'=>$vlan->id,'segments_id'=>$segment->id,'name'=>$prefix.$number.$i]);
			}
		}
		// Без фильтра по сетям JOIN также не должен размножать строки.
		$all=(new NetVlansSearch())->search([]);
		$all->query->andWhere(['net_vlans.id'=>$ids]);
		$this->assertSame(2,$all->totalCount);
		$search=new NetVlansSearch();
		$params=['NetVlansSearch'=>['networks_ids'=>$prefix]];
		$provider=$search->search($params);
		$provider->sort->setAttributeOrders(['vlan'=>SORT_ASC]);
		$provider->pagination->pageSize=1;
		$this->assertSame(2,$provider->totalCount);
		foreach ($ids as $page=>$id) {
			$provider->pagination->setPage($page);
			$provider->refresh();
			$this->assertEquals([$id],$provider->keys);
		}
		$params['NetVlansSearch']['networks_ids'].='10';
		$columns=require Yii::getAlias('@app/views/net-vlans/columns.php');
		foreach ([$search->search($params),$search->searchDomain($domain->id,$params)] as $list) {
			$rows=$list->models;
			$this->assertEquals([$ids[0]],array_column($rows,'id'));
			$this->assertFalse($rows[0]->isRelationPopulated('networks'));
			$this->prepare($columns,$rows,['networks_ids']);
			$this->assertSame(0,$this->queryCount(function () use ($rows,$segment) {
				$this->assertCount(2,$rows[0]->networks);
				foreach ($rows[0]->networks as $network) {
					$this->assertEquals($segment->id,$network->segment->id);
					$this->assertTrue($network->segment->isRelationPopulated('marker'));
				}
			}));
		}
	}

	/** Количество единиц по типу учитывает все модели и нулевые значения без создания объектов моделей. */
	public function testTechTypeCounts(): void
	{
		$type=$this->createRow(TechTypes::class);
		$empty=$this->createRow(TechTypes::class);
		foreach ([1,2] as $count) {
			$model=$this->createRow(TechModels::class,['type_id'=>$type->id]);
			for ($i=0;$i<$count;$i++) $this->createRow(Techs::class,['model_id'=>$model->id]);
		}
		$rows=TechTypes::find()->where(['id'=>[$type->id,$empty->id]])->orderBy('id')->all();
		TechTypes::flushCountsCaches();
		$this->assertSame(1,$this->queryCount(function () use ($rows) {
			$this->assertSame([3,0],array_column($rows,'usages'));
		}));
		$this->assertEquals([2,0],array_column($rows,'techModelsCount'));
		foreach ($rows as $row) $this->assertFalse($row->isRelationPopulated('techModels'));
		// Списанное оборудование тоже входит в счётчик. Проверяем пересчёт после сохранения.
		$archive=$this->createRow(TechStates::class,['archived'=>1]);
		$this->createRow(Techs::class,['model_id'=>$model->id,'state_id'=>$archive->id]);
		$this->assertSame(4,$rows[0]->usages);
	}
}
