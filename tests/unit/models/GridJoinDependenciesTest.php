<?php

namespace tests\unit\models;

use app\generation\ModelFactory;
use app\models\Comps;
use app\models\IntegrationsLogSearch;
use app\models\LoginJournalSearch;
use app\models\Materials;
use app\models\MaterialsUsages;
use app\models\MaterialsUsagesSearch;
use app\models\NetIps;
use app\models\NetIpsSearch;
use app\models\PortsSearch;
use app\models\Techs;
use app\models\Users;
use app\tests\_support\GridQueryCountTrait;
use Codeception\Test\Unit;
use Yii;
use yii\db\Transaction;

/** Проверяет зависимости запроса строк отдельно от связей, загружаемых для ячеек страницы. */
class GridJoinDependenciesTest extends Unit
{
	use GridQueryCountTrait;

	private Transaction $transaction;
	private array $params;

	/** Фильтры и сортировки берём из тех же параметров, что и при открытии списка. */
	protected function _before(): void
	{
		$this->transaction=Yii::$app->db->beginTransaction();
		$this->params=Yii::$app->request->queryParams;
		Yii::$app->request->setQueryParams([]);
	}

	/** Откатываем данные фабрики и возвращаем исходный URL. */
	protected function _after(): void
	{
		$this->transaction->rollBack();
		Yii::$app->request->setQueryParams($this->params);
	}

	/** Указываем только таблицы, необходимые конкретному условию и порядку выдачи. */
	public static function searches(): iterable
	{
		$cases=[
			'Soft'=>[
				[[],null,['manufacturers']],
				[['comment'=>'x'],'comment',[]],
				[['descr'=>'x'],'comment',['manufacturers']],
			],
			'Networks'=>[
				[[],null,[]],
				[['segments_id'=>1],'name',[]],
				[['segment'=>'x'],'-domain',['segments','net_vlans','net_domains']],
				[['vlan'=>'x'],'vlan',['net_vlans']],
			],
			'NetIps'=>[
				[['comment'=>'x'],null,[]],
				[['network'=>'x'],'-vlan',['networks','net_vlans']],
				[['vlan'=>'x'],null,['networks','net_vlans']],
			],
			'MaterialsUsages'=>[
				[[],null,[]],
				[['materials_id'=>1],'date',[]],
				[['material'=>'x'],'-place',['materials','materials_types']],
				[['to'=>'x'],'to',['techs']],
			],
			'LoginJournal'=>[
				[[],null,[]],
				[['comp_name'=>'x'],'id',[]],
				[['users_id'=>'x'],null,['users']],
				[['comps_id'=>'x'],null,['comps']],
			],
			'Absences'=>[[['comment'=>'x'],null,[]],[['objects'=>'x'],null,['users']]],
			'DnsNames'=>[[['host'=>'x'],null,[]],[['fqdn'=>'x'],null,['domains']]],
			'IntegrationsLog'=>[[[],null,[]],[['users_id'=>'x'],null,['users']]],
			'Notifications'=>[[['subject'=>'x'],null,[]],[['objects'=>'x'],null,['users']]],
			'Ports'=>[
				[[],null,[]],
				[['link_techs_id'=>'x'],null,['ports','techs']],
				[['techs_id'=>'x'],'-techs_id',['techs']],
			],
			'TechModels'=>[[[],null,['tech_types']],[['name'=>'x'],null,['tech_types','manufacturers']]],
			'NetVlans'=>[
				// Сортировка по унаследованному имени требует соединения с резервом той же таблицы.
				[[],null,['net_vlans']],
				[['vlan'=>'10'],'vlan',[]],
				[['comment'=>'x'],'domain_id',['net_vlans','net_domains']],
			],
			'Materials'=>[
				[[],null,['materials_types']],
				[['comment'=>'x'],'date',[]],
				[['model'=>'x'],'-comment',['materials_types']],
			],
		];
		foreach ($cases as $model=>$variants) {
			foreach ($variants as [$filters,$sort,$tables]) {
				$label=$model.' / '.implode(',',array_keys($filters)).' / '.($sort??'default');
				yield $label=>['app\\models\\'.$model.'Search',$filters,$sort,$tables];
			}
		}
	}

	/**
	 * Исполняем SQL с фактическим ORDER BY даже при пустом результате, как в SearchQueryTest.
	 * @dataProvider searches
	 */
	public function testDependencies(string $class,array $filters,?string $sort,array $expected): void
	{
		$search=new $class();
		$params=[$search->formName()=>$filters,'sort'=>$sort];
		Yii::$app->request->setQueryParams($params);
		$provider=$search->search($params,[]);
		$this->assertEmpty($search->getErrors());
		$query=clone $provider->query;
		if ($sort!==null) $this->assertArrayHasKey(ltrim($sort,'-'),$provider->sort->getAttributeOrders());
		$query->addOrderBy($provider->sort->getOrders());
		$command=$query->limit(0)->createCommand();
		$command->queryAll();
		// Включаем JOIN внутри подзапросов. Агрегаты вида JOIN (SELECT ...) сами по себе не связи.
		preg_match_all('/\bJOIN\s+\x60?(\w+)/i',$command->sql,$tables);
		$this->assertEqualsCanonicalizing($expected,$tables[1],$command->sql);
	}

	/** При совпадении значений связанных полей порядок страниц не зависит от плана соединения. */
	public function testRelatedOrderTies(): void
	{
		foreach (['Networks'=>['domain','networks.id'],'NetIps'=>['vlan','net_ips.id'],
			'Ports'=>['techs_id','ports.id'],'NetVlans'=>['name','net_vlans.id'],
			'Materials'=>['type','materials.id'],'MaterialsUsages'=>['material','materials_usages.id']] as $name=>[$field,$id]) {
			$class='app\\models\\'.$name.'Search';
			foreach ([$field,'-'.$field] as $sort) {
				Yii::$app->request->setQueryParams(['sort'=>$sort]);
				$orders=(new $class())->search([])->sort->getOrders();
				$this->assertSame($id,array_key_last($orders),$name.' / '.$sort);
				$this->assertSame(SORT_ASC,$orders[$id]);
			}
		}
	}

	/** При смене плана JOIN состав страниц без выбора колонки должен оставаться определённым. */
	public function testDefaultPageOrder(): void
	{
		foreach ([NetIpsSearch::class=>'net_ips.id',PortsSearch::class=>'ports.id'] as $class=>$key) {
			$this->assertSame([$key=>SORT_ASC],(new $class())->search([])->sort->getOrders(),$class);
		}
	}

	/** По умолчанию новые события идут первыми. Равные значения явной сортировки разбираем по ID. */
	public function testJournalPageOrder(): void
	{
		$this->assertSame(['login_journal.calc_time'=>SORT_DESC,'login_journal.id'=>SORT_DESC],
			(new LoginJournalSearch())->search([])->sort->getOrders());
		Yii::$app->request->setQueryParams(['sort'=>'-comp_name']);
		$this->assertSame(['login_journal.comp_name'=>SORT_DESC,'login_journal.id'=>SORT_ASC],
			(new LoginJournalSearch())->search([])->sort->getOrders());
	}

	/** Совпадение одной ОС или устройства оставляет все назначения и одну строку на IP. */
	public function testAttachedCollections(): void
	{
		$token=uniqid();
		$comps=$techs=$users=[];
		for ($i=0;$i<2;$i++) {
			$comps[]=ModelFactory::create(Comps::class,['empty'=>true,'overrides'=>['name'=>$token.'c'.$i]])->id;
			$tech=ModelFactory::create(Techs::class,['empty'=>true]);
			$techs[]=$tech->id;
			$users[]=ModelFactory::create(Users::class,['empty'=>true])->id;
		}
		$ip=ModelFactory::create(NetIps::class,['empty'=>true,'overrides'=>[
			'techs_ids'=>$techs,'comps_ids'=>$comps,'users_ids'=>$users,
		]]);
		foreach ([$token.'c0',$tech->num,$token.'|'.$tech->num] as $filter) {
			$p=(new NetIpsSearch())->search(['NetIpsSearch'=>['attached'=>$filter]]);
			$this->assertSame(1,$p->totalCount);
			$this->assertEquals([$ip->id],$p->keys);
			$row=$p->models[0];
			$this->assertSame(0,$this->queryCount(function () use ($row) {
				foreach (['comps','techs','users'] as $name) $this->assertCount(2,$row->$name);
			}));
			// У пользователя нет поля в условии поиска по номеру устройства или имени ОС.
			$this->assertStringNotContainsString('ips_in_users',$p->query->createCommand()->sql);
		}
	}

	/** Ошибка другого поля не должна возвращать запрос с дубликатами и недостающей связью сортировки. */
	public function testInvalidIpFilter(): void
	{
		$ip=ModelFactory::create(NetIps::class,['empty'=>true,'overrides'=>[
			'users_ids'=>[ModelFactory::create(Users::class,['empty'=>true])->id,
				ModelFactory::create(Users::class,['empty'=>true])->id],
		]]);
		$search=new NetIpsSearch();
		$params=['NetIpsSearch'=>['mask'=>'invalid'],'sort'=>'vlan'];
		Yii::$app->request->setQueryParams($params);
		$p=$search->search($params);
		$this->assertTrue($search->hasErrors('mask'));
		$p->query->andWhere(['net_ips.id'=>$ip->id]);
		$this->assertSame(1,$p->totalCount);
		$this->assertEquals([$ip->id],$p->keys);
	}

	/** Фильтр по скрытому получателю работает без создания моделей оборудования. */
	public function testUsageLayout(): void
	{
		$tech=ModelFactory::create(Techs::class,['empty'=>true]);
		$material=ModelFactory::create(Materials::class,['empty'=>true,'overrides'=>['count'=>3]]);
		$row=ModelFactory::create(MaterialsUsages::class,['empty'=>true,'overrides'=>[
			'materials_id'=>$material->id,'techs_id'=>$tech->id,'count'=>1,
		]]);
		$params=['MaterialsUsagesSearch'=>['id'=>$row->id,'to'=>$tech->num]];
		$p=(new MaterialsUsagesSearch())->search($params,['date']);
		$this->assertEquals([$row->id],$p->keys);
		$this->assertFalse($p->models[0]->isRelationPopulated('tech'));
		$this->assertFalse($p->models[0]->isRelationPopulated('material'));

		$p=(new MaterialsUsagesSearch())->search($params,['place','material','count','cost','charge','to']);
		$item=$p->models[0];
		$this->assertSame(0,$this->queryCount(function () use ($item,$tech) {
			$this->assertStringContainsString($tech->num,$item->to);
			$this->assertNotNull($item->material->place);
			$this->assertNotNull($item->material->type);
			$item->currency;
		}));
	}

	/** Каждое поле расхода работает отдельно от соседних колонок, включая псевдоним материала. */
	public function testSingleUsageColumn(): void
	{
		$paths=['place'=>'material.place','material'=>'material.type','count'=>'material.type',
			'cost'=>'material.currency','charge'=>'material.currency','to'=>'tech'];
		foreach ($paths as $field=>$path) {
			$query=(new MaterialsUsagesSearch())->search([],[$field])->query;
			$this->assertSame([$path],$query->with,$field);
		}
	}

	/** Инициатор интеграции нужен для вывода только при видимой колонке. */
	public function testInitiatorLayout(): void
	{
		foreach ([[],['users_id']] as $columns) {
			$query=(new IntegrationsLogSearch())->search([],$columns)->query;
			// При сборке SQL Yii может добавить жадную загрузку через joinWith().
			$query->createCommand();
			$this->assertSame((bool)$columns,in_array('user',$query->with??[],true));
		}
	}
}
