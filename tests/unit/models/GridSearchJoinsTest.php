<?php

namespace tests\unit\models;

use app\generation\ModelFactory;
use app\models\AccessTypes;
use app\models\Aces;
use app\models\AcesSearch;
use app\models\Acls;
use app\models\base\ArmsModel;
use app\models\Comps;
use app\models\CompsSearch;
use app\models\Contracts;
use app\models\Services;
use app\models\Soft;
use app\models\Techs;
use app\models\TechsSearch;
use app\models\Users;
use app\modules\schedules\models\Schedules;
use app\modules\schedules\models\SchedulesAclSearch;
use app\modules\schedules\models\SchedulesSearch;
use app\tests\_support\GridQueryCountTrait;
use Codeception\Test\Unit;
use Yii;
use yii\db\ActiveQuery;
use yii\db\Transaction;

/** Проверяем состав страниц и промежуточную выборку при нескольких независимых коллекциях. */
class GridSearchJoinsTest extends Unit
{
	use GridQueryCountTrait;

	private Transaction $transaction;
	private array $params;

	/** Фабрика готовит связи внутри одной откатываемой транзакции. */
	protected function _before(): void
	{
		$this->transaction=Yii::$app->db->beginTransaction();
		$this->params=Yii::$app->request->getQueryParams();
		Yii::$app->request->setQueryParams([]);
	}

	/** Возвращаем параметры сортировки и состояние БД. */
	protected function _after(): void
	{
		Yii::$app->request->setQueryParams($this->params);
		$this->transaction->rollBack();
	}

	/** Задаём только проверяемые свойства и связи. */
	private function createRow(string $class,array $overrides=[]): ArmsModel
	{
		return ModelFactory::create($class,['empty'=>true,'overrides'=>$overrides]);
	}

	/** Текст, ID сервиса и тип доступа ограничивают ACE независимо от раскладки и архива. */
	public function testAceFiltersAndPage(): void
	{
		$token=uniqid('ace');
		$resources=$this->createRow(Services::class,['name'=>$token.'Resource','archived'=>0]);
		$acl=$this->createRow(Acls::class,['services_id'=>$resources->id]);
		$subject=$this->createRow(Services::class,['name'=>$token.'Subject','archived'=>0]);
		$type=$this->createRow(AccessTypes::class,['name'=>$token.'Type']);
		$links=[
			'acls_id'=>$acl->id,
			'users_ids'=>[$this->createRow(Users::class)->id,$this->createRow(Users::class)->id],
			'comps_ids'=>[$this->createRow(Comps::class)->id,$this->createRow(Comps::class)->id],
			'services_ids'=>[$subject->id,$this->createRow(Services::class)->id],
			'access_types_ids'=>[$type->id,$this->createRow(AccessTypes::class)->id],
		];
		$first=$this->createRow(Aces::class,$links);
		$second=$this->createRow(Aces::class,$links);
		$other=$this->createRow(Aces::class,['services_ids'=>[$this->createRow(Services::class)->id]]+$links);
		$filters=[
			'ids'=>[$first->id,$second->id,$other->id],
			'subjects'=>$token.'Subject','resource'=>$token.'Resource','access_types'=>$token.'Type',
			'services_subject_ids'=>[$subject->id],
		];
		foreach ([true,false] as $archive) {
			foreach ([[],['subjects','resource','access_types','transit']] as $columns) {
				$search=new AcesSearch(['archived'=>$archive]);
				$p=$search->search([$search->formName()=>$filters],$columns);
				$p->query->orderBy('aces.id');
				$p->pagination->pageSize=1;
				$this->assertSame(2,$p->totalCount);
				foreach ([$first,$second] as $page=>$expected) {
					$p->pagination->setPage($page);
					$p->refresh();
					$this->assertEquals([$expected->id],$p->getKeys());
					$row=$p->getModels()[0];
					$this->assertSame((bool)$columns,$row->isRelationPopulated('services'));
					// Фильтр по одному участнику не должен сужать коллекции страницы.
					if ($columns) $this->assertSame(0,$this->queryCount(function () use ($row) {
						foreach (['users','comps','services','accessTypes'] as $field) $this->assertCount(2,$row->$field);
					}));
				}
			}
		}

		// Без фильтров по связям несколько коллекций не должны давать декартово произведение до DISTINCT.
		$search=new AcesSearch(['archived'=>true]);
		$search->ids=[$first->id,$second->id];
		$p=$search->search([],['subjects','access_types','transit']);
		$this->assertStringNotContainsString(' JOIN ',$p->query->createCommand()->rawSql);
	}

	/** Считаем комбинации до GROUP BY и гидратации, когда Yii ещё не скрыл дубли. */
	private function rawIds(ActiveQuery $query): array
	{
		$source=clone $query;
		$source->select($query->modelClass::tableName().'.id')->groupBy([])->distinct(false);
		return $source->createCommand()->queryColumn();
	}

	/** ОС, услуги и документы загружаются целиком, не размножая оборудование и не меняя порядок по num. */
	public function testTechCollections(): void
	{
		$prefix='T'.substr(uniqid(),-5).'-';
		$links=[
			'hostname'=>null,
			'services_ids'=>[$this->createRow(Services::class)->id,$this->createRow(Services::class)->id],
			'contracts_ids'=>[$this->createRow(Contracts::class)->id,$this->createRow(Contracts::class)->id],
		];
		$one=$this->createRow(Techs::class,['num'=>$prefix.'2']+$links);
		$two=$this->createRow(Techs::class,['num'=>$prefix.'1']+$links);
		$this->createRow(Comps::class,['arm_id'=>$one->id,'name'=>uniqid('mmm'),'ignore_hw'=>0]);
		$main=$this->createRow(Comps::class,['arm_id'=>$two->id,'name'=>uniqid('zzz'),'ignore_hw'=>0]);
		$other=$this->createRow(Comps::class,['arm_id'=>$two->id,'name'=>uniqid('bbb'),'ignore_hw'=>0]);
		$vm=$this->createRow(Comps::class,['arm_id'=>$two->id,'name'=>uniqid('aaa'),'ignore_hw'=>1]);
		$ids=[$one->id,$two->id];
		$p=(new TechsSearch(['ids'=>$ids]))->search([]);
		$this->assertSame(2,$p->totalCount);
		$this->assertSame(['num'=>SORT_ASC],$p->sort->getAttributeOrders());
		$this->assertEquals([$two->id,$one->id],$p->getKeys());
		$this->assertSame(0,$this->queryCount(function () use ($p,$main,$other,$vm) {
			// В самой коллекции физические ОС по-прежнему идут по имени перед виртуальными.
			$this->assertEquals([$other->id,$main->id,$vm->id],array_column($p->models[0]->comps,'id'));
			$this->assertEquals($main->id,$p->models[0]->comp->id);
			foreach ($p->models as $tech) {
				$this->assertCount(2,$tech->contracts);
				$this->assertCount(2,$tech->services);
			}
		}));
		$this->assertEqualsCanonicalizing($ids,$this->rawIds($p->query));

		// В колонке ОС показывается основная ОС. У второй записи это zzz, хотя список начинается с bbb.
		foreach (['comp_id'=>$ids,'-comp_id'=>array_reverse($ids),'-num'=>$ids] as $sort=>$expected) {
			Yii::$app->request->setQueryParams(['sort'=>$sort]);
			$p=(new TechsSearch(['ids'=>$ids]))->search([]);
			$this->assertEquals($expected,$p->getKeys(),$sort);
			$this->assertEqualsCanonicalizing($ids,$this->rawIds($p->query));
		}
	}

	/** При совпадении значений выбранной колонки порядок страниц определяет ID оборудования. */
	public function testTechSortPages(): void
	{
		$ids=[];
		for ($i=0;$i<2;$i++) $ids[]=$this->createRow(Techs::class,['inv_num'=>'same'])->id;
		Yii::$app->request->setQueryParams(['sort'=>'-inv_num']);
		$p=(new TechsSearch(['ids'=>$ids]))->search([]);
		$this->assertSame(['techs.inv_num'=>SORT_DESC,'techs.id'=>SORT_ASC],$p->sort->getOrders());
		$p->pagination->pageSize=1;
		foreach ($ids as $page=>$id) {
			$p->pagination->setPage($page);
			$p->refresh();
			$this->assertEquals([$id],$p->getKeys());
		}
	}

	/** Обе программы и оба сервиса загружаются полностью даже при фильтре по одному из них. */
	public function testComputerCollections(): void
	{
		$soft=[$this->createRow(Soft::class)->id,$this->createRow(Soft::class)->id];
		$services=[$this->createRow(Services::class)->id,$this->createRow(Services::class)->id];
		$comp=$this->createRow(Comps::class,['archived'=>0,'soft_ids'=>$soft,'services_ids'=>$services]);
		$search=new CompsSearch(['ids'=>[$comp->id]]);
		$query=$search->search([])->query;
		foreach (['soft_ids','linkedSoft_ids'] as $field) {
			$search=new CompsSearch(['ids'=>[$comp->id]]);
			$p=$search->search([$search->formName()=>[$field=>$soft[0]]]);
			$this->assertEquals([$comp->id],$p->getKeys());
			$row=$p->models[0];
			$this->assertSame(0,$this->queryCount(function () use ($row,$soft,$services) {
				$this->assertEqualsCanonicalizing($soft,array_column($row->soft,'id'));
				$this->assertEqualsCanonicalizing($services,array_column($row->services,'id'));
			}));
		}
		$this->assertEquals([$comp->id],$this->rawIds($query));
	}

	/** По возрастанию сравниваем первые имена сервисов ОС, по убыванию — последние. */
	public function testComputerServiceOrder(): void
	{
		$token=uniqid();
		$a=$this->createRow(Services::class,['name'=>'A'.$token]);
		$m=$this->createRow(Services::class,['name'=>'M'.$token]);
		$n=$this->createRow(Services::class,['name'=>'N'.$token]);
		$z=$this->createRow(Services::class,['name'=>'Z'.$token]);
		$middle=$this->createRow(Comps::class,['archived'=>0,'services_ids'=>[$m->id]]);
		$both=$this->createRow(Comps::class,['archived'=>0,'services_ids'=>[$z->id,$a->id]]);
		$twin=$this->createRow(Comps::class,['archived'=>0,'services_ids'=>[$m->id]]);
		$next=$this->createRow(Comps::class,['archived'=>0,'services_ids'=>[$n->id]]);
		$empty=$this->createRow(Comps::class,['archived'=>0,'services_ids'=>[]]);
		$ids=[$middle->id,$both->id,$twin->id,$next->id,$empty->id];
		$sorted=[$both->id,$middle->id,$twin->id];
		$plain=(new CompsSearch(['ids'=>$ids]))->search([]);
		$this->assertStringNotContainsString('comps_in_services',$plain->query->createCommand()->rawSql);

		// В обоих направлениях пара A/Z опережает M. У двух ОС с M порядок задаёт ID.
		foreach (['services_ids'=>$z->name,'-services_ids'=>$a->name] as $sort=>$match) {
			Yii::$app->request->setQueryParams(['sort'=>$sort]);
			$p=(new CompsSearch(['ids'=>$ids]))->search([]);
			$this->assertSame(5,$p->totalCount);
			$expected=$sort==='services_ids'
				? [$empty->id,...$sorted,$next->id]
				: [$both->id,$next->id,$middle->id,$twin->id,$empty->id];
			$this->assertEquals($expected,$p->getKeys(),$sort);
			$this->assertEqualsCanonicalizing($ids,$this->rawIds($p->query));

			// Фильтр совпадает только с противоположным краем A/Z. В ячейке остаются оба сервиса.
			$search=new CompsSearch(['ids'=>$ids]);
			$p=$search->search([$search->formName()=>['services_ids'=>$match.'|'.$m->name]]);
			$this->assertSame(3,$p->totalCount);
			$this->assertEquals($sorted,$p->getKeys(),$sort);
			$this->assertEqualsCanonicalizing([$a->id,$z->id],array_column($p->models[0]->services,'id'));
		}
	}

	/** Чтение пустых фильтров ОС не должно запрашивать справочник ПО через поведение связей. */
	public function testSoftwareFilterInputs(): void
	{
		$search=new CompsSearch();
		$this->assertSame(0,$this->queryCount(function () use ($search) {
			$this->assertEmpty($search->soft_ids);
			$this->assertEmpty($search->softHits_ids);
		}));
	}

	/** Сохранённые ссылки индекса расписаний используют параметр второго провайдера Yii. */
	public function testScheduleSortLinks(): void
	{
		Yii::$app->request->setQueryParams(['dp-1-sort'=>'-name']);
		$p=(new SchedulesSearch())->search([]);
		$this->assertSame(['name'=>SORT_DESC],$p->getSort()->getAttributeOrders());
	}

	/** Для обычного графика услуги и записи по дням нужны после отбора. */
	public function testScheduleCollections(): void
	{
		$name=uniqid('week');
		$schedule=$this->createRow(Schedules::class,['name'=>$name]);
		for ($i=0;$i<2;$i++) $this->createRow(Services::class,['providing_schedule_id'=>$schedule->id]);
		$search=new SchedulesSearch();
		$p=$search->search([$search->formName()=>['name'=>$name]]);
		$this->assertEquals([$schedule->id],$p->getKeys());
		$this->assertCount(2,$p->models[0]->providingServices);
		$this->assertTrue($p->models[0]->isRelationPopulated('entries'));
		$this->assertEquals([$schedule->id],$this->rawIds($p->query));
	}

	/** Субъект и ресурс должны совпасть в одном ACL, тип доступа и субъект — в одной записи. */
	public function testAccessFilterScope(): void
	{
		$key=uniqid('access');
		$schedule=$this->createRow(Schedules::class,['name'=>$key]);
		$first=$this->createRow(Acls::class,['schedules_id'=>$schedule->id,'comment'=>$key.'First']);
		$other=$this->createRow(Acls::class,['schedules_id'=>$schedule->id,'comment'=>$key.'Other']);
		$type=$this->createRow(AccessTypes::class,['name'=>$key.'Type']);
		$this->createRow(Aces::class,['acls_id'=>$first->id,'comment'=>$key.'Alice','access_types_ids'=>[$type->id]]);
		$this->createRow(Aces::class,['acls_id'=>$first->id,'comment'=>$key.'Bob','access_types_ids'=>[$this->createRow(AccessTypes::class)->id]]);
		$this->createRow(Aces::class,['acls_id'=>$other->id,'comment'=>$key.'Carol']);
		foreach (['Alice'=>[$schedule->id],'Bob'=>[],'Carol'=>[]] as $subject=>$ids) {
			$search=new SchedulesAclSearch(['archived'=>true]);
			$p=$search->search([$search->formName()=>[
				'name'=>$key,'objects'=>$key.$subject,'resources'=>$key.'First','accessTypes'=>$type->name,
			]]);
			$this->assertEquals($ids,$p->getKeys());
		}
		// В запросе без текстовых условий достаточно проверить наличие ACL.
		$query=(new SchedulesAclSearch())->search([])->query;
		$this->assertStringNotContainsString('aces',$query->createCommand()->rawSql);
	}
}
