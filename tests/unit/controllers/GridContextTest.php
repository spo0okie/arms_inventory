<?php

namespace tests\unit\controllers;

use app\generation\ModelFactory;
use app\helpers\StringHelper;
use app\models\Aces;
use app\models\Acls;
use app\models\base\ArmsModel;
use app\models\Comps;
use app\models\LicGroups;
use app\models\Materials;
use app\models\MaterialsTypes;
use app\models\NetIps;
use app\models\Networks;
use app\models\NetworksSearch;
use app\models\OrgStruct;
use app\models\Partners;
use app\models\Segments;
use app\models\Services;
use app\models\Soft;
use app\models\SoftLists;
use app\models\SoftSearch;
use app\models\TechModels;
use app\models\Techs;
use app\models\TechTypes;
use app\models\Users;
use app\tests\_support\GridModelCounter;
use Codeception\Test\Unit;
use Yii;
use yii\base\View;
use yii\base\ViewEvent;
use yii\data\DataProviderInterface;
use yii\db\Transaction;
use yii\web\Response;

/** Проверяет границы вложенных таблиц от параметров действия до строк провайдера. */
class GridContextTest extends Unit
{
	private Transaction $transaction;
	private array $created=[];

	/** Для каждой проверки создаём собственные связанные и посторонние записи. */
	protected function _before(): void
	{
		$this->transaction=Yii::$app->db->beginTransaction();
	}

	/** В демо-базе списки ПО, их связи и часть истории хранятся в MyISAM без отката. */
	protected function _after(): void
	{
		$this->transaction->rollBack();
		$db=Yii::$app->db;
		if ($ids=$this->created[SoftLists::class]??[]) {
			$db->createCommand()->delete('soft_in_lists',['list_id'=>$ids])->execute();
			SoftLists::deleteAll(['id'=>$ids]);
		}
		// Удаляем только историю созданных в этом тесте объектов.
		foreach ([Networks::class,Segments::class,LicGroups::class] as $class) {
			if ($ids=$this->created[$class]??[]) {
				$db->createCommand()->delete($class::tableName().'_history',['master_id'=>$ids])->execute();
			}
		}
	}

	/** Данные для обязательных полей, не влияющих на состав таблицы, выбирает фабрика. */
	private function row(string $class,array $fields=[]): ArmsModel
	{
		$model=ModelFactory::create($class,['empty'=>true,'overrides'=>$fields]);
		$this->created[$class][]=$model->id;
		return $model;
	}

	/** Перехватываем параметры реального шаблона, не повторяя в тесте сборку запроса контроллера. */
	private function grid(string $route,int $id,array $params=[],string $provider='dataProvider'): DataProviderInterface
	{
		$app=Yii::$app;
		$before=$app->request->queryParams;
		$previous=$app->controller;
		$response=$app->response;
		[$controller,$action]=$app->createController($route);
		$controller->layout=false;
		$controller->action=$controller->createAction($action);
		$grid=null;
		$capture=static function(ViewEvent $event) use (&$grid,$provider) {
			if (!isset($event->params[$provider])) return;
			$grid=$event->params[$provider];
			$event->isValid=false;
		};
		$app->view->on(View::EVENT_BEFORE_RENDER,$capture);
		try {
			// AJAX-действия выставляют заголовки пагинации для своего ответа.
			$app->set('response',new Response());
			$app->controller=$controller;
			$app->request->setQueryParams(['id'=>$id]+$params);
			$controller->action->runWithParams($app->request->queryParams);
			$this->assertInstanceOf(DataProviderInterface::class,$grid,$route);
			// Пагинация и сортировка могут читать запрос только в момент получения строк.
			$grid->getModels();
			return $grid;
		} finally {
			$app->view->off(View::EVENT_BEFORE_RENDER,$capture);
			$app->set('response',$response);
			$app->request->setQueryParams($before);
			$app->controller=$previous;
		}
	}

	/** Поля родителя в поиске, посторонний фильтр с валидацией и имя таблицы в представлении. */
	public static function cards(): iterable
	{
		$cases=[
			'soft-lists'=>[SoftLists::class,Soft::class,'soft_lists_ids','manufacturers_id'],
			'partners'=>[Partners::class,Users::class,'org_id','Persg'],
			'org-struct'=>[OrgStruct::class,Users::class,'Orgeh','Persg'],
			'materials-types'=>[MaterialsTypes::class,Materials::class,'type_id','rest'],
			'tech-types'=>[TechTypes::class,Techs::class,'type_id','places_id'],
			'tech-models'=>[TechModels::class,Techs::class,'model_id','places_id'],
			'segments/networksProvider'=>[Segments::class,Networks::class,'segments_id','mask'],
			'segments/servicesProvider'=>[Segments::class,Services::class,'segment_id','is_end_user'],
			'soft'=>[Soft::class,Comps::class,'linkedSoft_ids','domain_id'],
			'soft/licProvider'=>[Soft::class,LicGroups::class,'soft_ids','id'],
		];
		foreach ($cases as $case=>$args) {
			yield $case=>[$case,...$args,false];
			yield $case.' invalid'=>[$case,...$args,true];
		}
	}

	/** Особые связи, для которых ключ поиска отличается от поля сохраняемой строки. */
	private function child(string $class,string $field,ArmsModel $parent): ArmsModel
	{
		$values=match ($class) {
			Soft::class,LicGroups::class=>[$field=>[$parent->id]],
			Comps::class=>['soft_ids'=>[$parent->id],'archived'=>0],
			Users::class=>['Uvolen'=>0]+($parent instanceof OrgStruct
				? ['org_id'=>$parent->org_id,'Orgeh'=>$parent->hr_id] : ['org_id'=>$parent->id]),
			Techs::class=>['model_id'=>$parent instanceof TechTypes
				? $this->row(TechModels::class,['type_id'=>$parent->id])->id : $parent->id],
			Materials::class=>['type_id'=>$parent->id,'count'=>2],
			Services::class,Networks::class=>[$field=>$parent->id,'archived'=>0],
		};
		return $this->row($class,$values);
	}

	/**
	 * Фильтр из URL не меняет владельца. Ошибка другого поля не должна открывать весь каталог.
	 * @dataProvider cards
	 */
	public function testCardScope(string $case,string $owner,string $class,string $field,string $invalid,bool $error): void
	{
		[$controller,$provider]=explode('/',$case)+[1=>'dataProvider'];
		$route=$controller.'/view';
		$parent=$this->row($owner);
		$other=$this->row($owner);
		$inside=$this->child($class,$field,$parent);
		$this->child($class,$field,$other);
		$form=StringHelper::className($class).'Search';
		$foreign=$other instanceof OrgStruct ? ['Orgeh'=>$other->hr_id,'org_id'=>$other->org_id] : [$field=>$other->id];
		if (!$error) {
			$plain=$this->grid($route,$parent->id,[],$provider);
			$this->assertSame(1,$plain->getTotalCount(),'Без фильтра');
			$this->assertEquals([$inside->id],$plain->getKeys());
		}
		$params=[$form=>$error ? [$invalid=>'invalid'] : $foreign];
		$grid=$this->grid($route,$parent->id,$params,$provider);
		$expected=$error ? [] : [$inside->id];
		$this->assertSame(count($expected),$grid->getTotalCount());
		$this->assertEquals($expected,$grid->getKeys());
	}

	/** У продукта из двух списков одно место до LIMIT. Вторая страница и фильтр работают внутри списка. */
	public function testProductPages(): void
	{
		$list=$this->row(SoftLists::class);
		$other=$this->row(SoftLists::class);
		$empty=$this->row(SoftLists::class);
		$ids=[];
		foreach ([[$list->id,$other->id],[$list->id],[$other->id]] as $i=>$groups) {
			$ids[]=$this->row(Soft::class,['soft_lists_ids'=>$groups,'comment'=>'card'.$i])->id;
		}
		$route='soft-lists/view';
		$this->assertSame(0,$this->grid($route,$empty->id)->getTotalCount());
		$grid=$this->grid($route,$list->id);
		$this->assertSame(2,$grid->getTotalCount());
		$grid->getPagination()->pageSize=1;
		$grid->getSort()->setAttributeOrders(['comment'=>SORT_ASC]);
		foreach ([0,1] as $page) {
			$grid->getPagination()->setPage($page);
			$grid->refresh();
			$this->assertEquals([$ids[$page]],$grid->getKeys());
		}
		$params=['SoftSearch'=>['soft_lists_ids'=>'','comment'=>'card1']];
		$this->assertEquals([$ids[1]],$this->grid($route,$list->id,$params)->getKeys());
	}

	/** Внешний запрос не должен размножать строку ПО даже при корректном скалярном фильтре. */
	public function testMembershipCount(): void
	{
		$list=$this->row(SoftLists::class);
		$other=$this->row(SoftLists::class);
		$product=$this->row(Soft::class,['soft_lists_ids'=>[$list->id,$other->id]]);
		$search=new SoftSearch();
		$grid=$search->search([$search->formName()=>['soft_lists_ids'=>$list->id]]);
		$this->assertFalse($search->hasErrors());
		$this->assertSame(1,$grid->totalCount);
		$this->assertEquals([$product->id],$grid->keys);
		$this->assertCount(2,$grid->models[0]->softLists);
	}

	/** В списке ПО для подписи нужен производитель, для счётчиков достаточно количеств. */
	public function testSoftwareRelations(): void
	{
		$product=$this->row(Soft::class);
		$links=['soft_ids'=>[$product->id]];
		$this->row(Comps::class,$links);
		$this->row(LicGroups::class,$links);
		$this->row(LicGroups::class,$links);
		ArmsModel::flushCountsCaches();
		try {
			$provider=(new SoftSearch())->search(['SoftSearch'=>['id'=>$product->id]]);
			$row=$provider->models[0];
			$this->assertTrue($row->isRelationPopulated('manufacturer'));
			$this->assertEquals([1,2],[$row->compsCount,$row->licGroupsCount]);
			foreach (['comps','licGroups','licItems','softLists'] as $name) {
				$this->assertFalse($row->isRelationPopulated($name),$name);
			}
		} finally {
			ArmsModel::flushCountsCaches();
		}
	}

	/** Счётчик архива не должен загружать вторую таблицу со связями. */
	public function testArchiveCounterWithoutPagination(): void
	{
		$token=uniqid('grid');
		$active=$this->row(Networks::class,['comment'=>$token,'archived'=>0]);
		$archive=$this->row(Networks::class,['comment'=>$token.'old','archived'=>1]);
		[$controller]=Yii::$app->createController('networks/index');
		$request=Yii::$app->request;
		$original=$request->queryParams;
		try {
			// Если найден только архив, автоматически открываем его лишь без явного выбора.
			foreach ([
				[[],$token,[$active->id],2],
				[['showArchived'=>1],$token,[$active->id,$archive->id],1],
				[[],$token.'old',[$archive->id],0],
				[['showArchived'=>0],$token.'old',[],1],
				[[],$token.'missing',[],0],
			] as [$params,$filter,$ids,$other]) {
				$request->setQueryParams($params+['NetworksSearch'=>['comment'=>$filter]]);
				$search=new NetworksSearch();
				$provider=$count=null;
				$loaded=GridModelCounter::measure(static function () use ($controller,&$search,&$provider,&$count) {
					$controller->archivedSearchInit($search,$provider,$count);
					$provider->getModels();
				});
				$this->assertFalse($provider->pagination);
				$this->assertEqualsCanonicalizing($ids,$provider->keys);
				$this->assertSame($other,$count);
				$this->assertSame(count($ids),$loaded[Networks::class]??0);
			}
		} finally {
			$request->setQueryParams($original);
		}
	}

	/** Пустой код подразделения не должен подбирать сотрудников соседних отделов. */
	public function testMissingDepartmentCode(): void
	{
		$org=$this->row(Partners::class);
		$department=$this->row(OrgStruct::class,['org_id'=>$org->id]);
		$this->row(Users::class,['org_id'=>$org->id,'Orgeh'=>'other','Uvolen'=>0]);
		// В старой записи допустима пустая строка. У новых фабрика генерирует код.
		$department->updateAttributes(['hr_id'=>'']);
		$grid=$this->grid('org-struct/view',$department->id);
		$this->assertSame(0,$grid->getTotalCount());
		$this->assertSame([],$grid->getKeys());
	}

	/** Вкладки входящих и исходящих доступов передают разные ограничения в один AJAX-обработчик. */
	public static function accessOwners(): iterable
	{
		yield 'services'=>[Services::class,'services'];
		yield 'segments'=>[Segments::class,'segments'];
		yield 'ips'=>[NetIps::class,'ips'];
	}

	/**
	 * Указанный вкладкой SearchOverride имеет приоритет над одноимённым полем поиска.
	 * @dataProvider accessOwners
	 */
	public function testAccessTabs(string $class,string $prefix): void
	{
		$source=$this->row($class);
		$resource=$this->row($class);
		$acl=$this->row(Acls::class,[$prefix.'_id'=>$resource->id]);
		$subject=$class===NetIps::class ? ['ips'=>$source->text_addr] : [$prefix.'_ids'=>[$source->id]];
		$ace=$this->row(Aces::class,['acls_id'=>$acl->id]+$subject);
		foreach (['subject'=>$source,'resource'=>$resource] as $side=>$owner) {
			$field=$prefix.'_'.$side.'_ids';
			$params=['source'=>'/','showArchived'=>1,'SearchOverride'=>[$field=>[$owner->id]],
				'AcesSearch'=>[$field=>[PHP_INT_MAX]]];
			$grid=$this->grid('aces/async-grid',$owner->id,$params);
			$this->assertSame(1,$grid->getTotalCount(),$side);
			$this->assertEquals([$ace->id],$grid->getKeys());
		}
	}

	/** Пустой набор разрешённых ID на вкладке сети не означает все записи. */
	public function testEmptyNetwork(): void
	{
		$network=$this->row(Networks::class);
		$outside=$this->row(Aces::class);
		$grid=$this->grid('networks/incoming-connections-list',$network->id,['AcesSearch'=>['ids'=>[$outside->id]]]);
		$this->assertSame(0,$grid->getTotalCount());
		$this->assertSame([],$grid->getKeys());
	}

	/** Группировка по имени не должна смешивать материалы разных категорий. */
	public function testMaterialGroups(): void
	{
		$category=$this->row(MaterialsTypes::class);
		$other=$this->row(MaterialsTypes::class);
		$material=$this->child(Materials::class,'type_id',$category);
		$this->child(Materials::class,'type_id',$other);
		$params=['groupBy'=>'name','MaterialsSearch'=>['type_id'=>$other->id]];
		$grid=$this->grid('materials-types/view',$category->id,$params);
		$this->assertCount(1,$grid->getModels());
		$this->assertEquals([$material->id],array_column($grid->getModels()[0]['models'],'id'));
	}
}
