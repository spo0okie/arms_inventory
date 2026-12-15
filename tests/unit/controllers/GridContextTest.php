<?php

namespace tests\unit\controllers;

use app\components\DynaGridWidget;
use app\components\ShowArchivedWidget;
use app\generation\ModelFactory;
use app\helpers\ModelHelper;
use app\helpers\StringHelper;
use app\models\AccessTypes;
use app\models\Aces;
use app\models\Acls;
use app\models\base\ArmsModel;
use app\models\Comps;
use app\models\LicGroups;
use app\models\MaintenanceJobs;
use app\models\MaintenanceReqs;
use app\models\Materials;
use app\models\MaterialsTypes;
use app\models\NetIps;
use app\models\Networks;
use app\models\NetworksSearch;
use app\models\OrgStruct;
use app\models\Partners;
use app\models\Sandboxes;
use app\models\Segments;
use app\models\Services;
use app\models\Soft;
use app\models\SoftLists;
use app\models\SoftSearch;
use app\models\Tags;
use app\models\TechModels;
use app\models\TechStates;
use app\models\Techs;
use app\models\TechTypes;
use app\models\Users;
use app\tests\_support\GridModelCounter;
use Codeception\Test\Unit;
use Yii;
use yii\base\Event;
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
	private function grid(string $route,int $id,array $params=[],string $provider='dataProvider',?array &$viewData=null): DataProviderInterface
	{
		$app=Yii::$app;
		$before=$app->request->queryParams;
		$previous=$app->controller;
		$response=$app->response;
		[$controller,$action]=$app->createController($route);
		$controller->layout=false;
		$controller->action=$controller->createAction($action);
		$grid=null;
		$capture=static function(ViewEvent $event) use (&$grid,$provider,&$viewData) {
			if (!isset($event->params[$provider])) return;
			$viewData=$event->params;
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
			if (in_array($route,['networks/incoming-connections-list','services/os-list','maintenance-jobs/children-tree','services/children-tree','aces/async-grid'],true)) {
				$this->assertSame((string)$grid->getTotalCount(),(string)$app->response->headers->get('X-Pagination-Total-Count'),$route);
			}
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

	/** В справочниках без Search проверяем запрос реального actionIndex в обоих режимах. */
	public function testArchiveWithoutSearch(): void
	{
		foreach (ModelHelper::getModelClasses() as $class) {
			$id=StringHelper::class2Id($class);
			if (!is_file(Yii::getAlias('@app/views/'.$id.'/columns.php')) || class_exists($class.'Search')) continue;
			if (!(new $class())->hasAttribute('archived')) continue;
			$row=$this->row($class,['archived'=>1]);
			foreach ([0,1] as $show) {
				$grid=$this->grid($id.'/index',0,['showArchived'=>$show]);
				$this->assertSame((bool)$show,$grid->query->andWhere(['id'=>$row->id])->exists(),$class);
			}
		}
	}

	/** Компактный список сегментов получает флаг страницы без отдельной формы поиска. */
	public function testCompactArchive(): void
	{
		$archived=$this->row(Segments::class,['archived'=>1]);
		foreach ([0,1] as $show) {
			$grid=$this->grid('segments/list',0,['showArchived'=>$show]);
			$this->assertSame((bool)$show,in_array($archived->id,$grid->getKeys()));
		}
	}

	/** Те же вложенные поиски проверяем с архивной строкой вместо действующей. */
	public static function archiveCards(): iterable
	{
		foreach (self::cards() as $key=>[$case,$owner,$class,$field,,$error]) {
			$search=$class.'Search';
			if (!$error && (new $search())->canSetProperty('archived'))
				yield $key=>[$case,$owner,$class,$field];
		}
	}

	/**
	 * Увольнение, статус оборудования и физический флаг должны менять и строки, и счётчик.
	 * @dataProvider archiveCards
	 */
	public function testArchiveCardScope(string $case,string $owner,string $class,string $field): void
	{
		[$controller,$provider]=explode('/',$case)+[1=>'dataProvider'];
		$parent=$this->row($owner);
		$inside=$this->child($class,$field,$parent);
		$inside->updateAttributes(match ($class) {
			Users::class=>['Uvolen'=>1,'resign_defer'=>0],
			Techs::class=>['state_id'=>$this->row(TechStates::class,['archived'=>1])->id],
			default=>['archived'=>1],
		});
		foreach ([0,1] as $show) {
			$grid=$this->grid($controller.'/view',$parent->id,['showArchived'=>$show],$provider);
			$this->assertEquals($show?[$inside->id]:[],$grid->getKeys(),$case.' showArchived='.$show);
			$this->assertSame($show,$grid->getTotalCount());
		}
	}

	/** В одном списке сервиса встречаются ОС и оборудование с разными признаками архива. */
	public function testMixedServiceArchive(): void
	{
		$service=$this->row(Services::class);
		$state=$this->row(TechStates::class,['archived'=>1]);
		$this->row(Techs::class,['services_ids'=>[$service->id],'state_id'=>$state->id]);
		$this->row(Comps::class,['services_ids'=>[$service->id],'archived'=>1]);
		$active=$this->row(Comps::class,['services_ids'=>[$service->id],'archived'=>0]);
		foreach ([0,1] as $show) {
			$grid=$this->grid('services/os-list',$service->id,['showArchived'=>$show]);
			$this->assertSame($show?3:1,$grid->getTotalCount());
			$this->assertContains($active->id,$grid->getKeys());
		}
	}

	/** Дочерняя ветвь включает корень. Заголовок ответа считает только видимые узлы. */
	public function testArchiveTree(): void
	{
		foreach (['maintenance-jobs'=>MaintenanceJobs::class,'services'=>Services::class] as $route=>$class) {
			$parent=$this->row($class,['archived'=>0]);
			$this->row($class,['parent_id'=>$parent->id,'archived'=>1]);
			foreach ([0,1] as $show) {
				$grid=$this->grid($route.'/children-tree',$parent->id,['showArchived'=>$show]);
				$this->assertSame(1+$show,$grid->getTotalCount(),$route);
			}
		}
	}

	/** Входящий IP-доступ к архивной сети должен появиться вместе со счётчиком вкладки. */
	public function testNetworkArchive(): void
	{
		// В процессе уже могли читать связи другого доступа до создания нашего.
		(new Aces())->getAccessLinks();
		$target=$this->row(Networks::class,['archived'=>1]);
		$acl=$this->row(Acls::class,['networks_id'=>$target->id]);
		$ace=$this->row(Aces::class,[
			'acls_id'=>$acl->id,
			'access_types_ids'=>[$this->row(AccessTypes::class,['is_ip'=>1])->id],
			'services_ids'=>[$this->row(Services::class,['archived'=>0])->id],
		]);
		AccessTypes::invalidateAllItemsCache();
		$this->assertTrue($ace->hasIpAccess(),'Новый IP-доступ должен быть виден сразу после записи');
		foreach ([1,0] as $show) {
			$grid=$this->grid('networks/incoming-connections-list',$target->id,['showArchived'=>$show]);
			$this->assertEquals($show?[$ace->id]:[],$grid->getKeys());
		}
	}

	/** Архивность адреса берётся у его сети. Подсказка сети следует тому же переключателю. */
	public function testIpArchive(): void
	{
		$net=$this->row(Networks::class,['text_addr'=>'192.0.2.0/28','archived'=>1]);
		$ip=$this->row(NetIps::class,['text_addr'=>'192.0.2.2']);
		$this->assertEquals($net->id,$ip->networks_id);
		foreach ([0,1] as $show) {
			$params=['showArchived'=>$show,'NetIpsSearch'=>['text_addr'=>$ip->text_addr]];
			$grid=$this->grid('net-ips/index',0,$params,viewData:$data);
			$this->assertEquals($show?[$ip->id]:[],$grid->getKeys());
			$this->assertSame(1-$show,$data['switchArchivedCount']);
			$params['NetIpsSearch']['text_addr']='192.0.2.3';
			$this->grid('net-ips/index',0,$params,viewData:$data);
			$this->assertEquals($show?$net->id:null,$data['networkProvider']->models[0]->id??null);
		}
		$ip->updateAttributes(['networks_id'=>null]);
		$grid=$this->grid('net-ips/index',0,['showArchived'=>0,'NetIpsSearch'=>['text_addr'=>$ip->text_addr]]);
		$this->assertEquals([$ip->id],$grid->getKeys());
	}

	/** У каталога ПО два независимых переключателя, каждый считает изменение при фиксированном втором. */
	public function testSoftwareArchive(): void
	{
		$token=uniqid('grid');
		foreach ([0,1] as $flag) {
			$component=$this->row(Soft::class,['archived'=>$flag,'comment'=>$token.'part'.$flag]);
			$this->row(Soft::class,['archived'=>$flag,'comment'=>$token,'components_ids'=>[$component->id]]);
		}
		foreach ([0,1] as $show) {
			foreach ([0,1] as $components) {
				$params=['showArchived'=>$show,'showComponents'=>$components,'SoftSearch'=>['comment'=>$token]];
				$grid=$this->grid('soft/index',0,$params,viewData:$data);
				$this->assertSame((1+$show)*(1+$components),$grid->getTotalCount());
				$this->assertSame((2-$show)*(1+$components),$data['switchArchivedCount']);
				$this->assertSame(($components?-1:1)*(1+$show),$data['componentDelta']);
			}
		}
		// В единственном результате могут совпасть оба признака.
		$filter=['SoftSearch'=>['comment'=>$token.'part1']];
		$grid=$this->grid('soft/index',0,$filter,viewData:$data);
		$this->assertEquals([$component->id],$grid->getKeys());
		$this->assertTrue($data['showComponents']);
		$this->assertTrue((bool)$data['searchModel']->archived);
		foreach (['showArchived','showComponents'] as $name) {
			$this->assertSame([], $this->grid('soft/index',0,$filter+[$name=>0])->getKeys());
		}
	}

	/** Страницы с архивируемыми строками. Для фоновых вкладок задаём число ожидаемых URL. */
	public static function archivePages(): iterable
	{
		foreach ([
			'maintenance-jobs'=>[MaintenanceJobs::class,1],
			'maintenance-reqs'=>[MaintenanceReqs::class,0],
			'partners'=>[Partners::class,0],
			'org-struct'=>[OrgStruct::class,0],
			'tech-types'=>[TechTypes::class,0],
			'tech-models'=>[TechModels::class,0],
			'sandboxes'=>[Sandboxes::class,0],
			'soft-lists'=>[SoftLists::class,0],
			'soft'=>[Soft::class,0],
			'tags'=>[Tags::class,0],
			'segments'=>[Segments::class,2],
			'net-ips'=>[NetIps::class,2],
			'networks'=>[Networks::class,1],
			'services'=>[Services::class,4],
		] as $id=>$args) yield $id=>[$id,...$args];
	}

	/**
	 * Рендерим карточку с настоящими вкладками. Перехватываем только рендер тяжёлых ячеек.
	 * @dataProvider archivePages
	 */
	public function testSharedArchiveSwitch(string $id,string $class,int $requests): void
	{
		$app=Yii::$app;
		// В этих карточках запрос связи попадает в таблицу напрямую, без search().
		$fields=[];
		$relations=[];
		if ($class===MaintenanceReqs::class || $class===Tags::class) {
			$fields['services_ids']=[$this->row(Services::class,['archived'=>1])->id];
			$relations=['tags-services-list'];
			if ($class===MaintenanceReqs::class) {
				$state=$this->row(TechStates::class,['archived'=>1]);
				$fields['techs_ids']=[$this->row(Techs::class,['state_id'=>$state->id])->id];
				$fields['comps_ids']=[$this->row(Comps::class,['archived'=>1])->id];
				$fields['jobs_ids']=[$this->row(MaintenanceJobs::class,['archived'=>1])->id];
				$relations=['reqs-services','reqs-comps','reqs-techs','reqs-jobs'];
			}
		}
		$model=$this->row($class,$fields);
		$controller=$app->controller;
		$before=$app->request->queryParams;
		$viewParams=$app->view->params;
		$archive=ShowArchivedWidget::$defaultValue;
		$skip=static function(Event $event) use (&$counts,$relations) {
			$grid=$event->sender;
			if (in_array($grid->id,$relations,true)) $counts[$grid->id]=$grid->dataProvider->totalCount;
			$event->isValid=false;
		};
		$record=static function(Event $event) use (&$switches) { $switches[]=$event->sender; };
		Event::on(DynaGridWidget::class,DynaGridWidget::EVENT_BEFORE_RUN,$skip);
		Event::on(ShowArchivedWidget::class,ShowArchivedWidget::EVENT_BEFORE_RUN,$record);
		try {
			foreach ([0,1] as $show) {
				$switches=[];
				$counts=[];
				$app->view->params=[];
				ShowArchivedWidget::$defaultValue=true;
				[$page]=$app->createController($id.'/view');
				$app->controller=$page;
				$page->layout=false;
				$page->action=$page->createAction('view');
				$app->request->setQueryParams(['id'=>$model->id,'showArchived'=>$show]);
				$html=$page->action->runWithParams(['id'=>$model->id]);
				$this->assertCount(1,$switches,$id);
				$this->assertTrue($switches[0]->reload,$id);
				$this->assertSame((bool)$show,(bool)$switches[0]->state);
				$this->assertEquals(array_fill_keys($relations,$show),$counts,$id);
				// Ссылка source содержит параметры родителя, проверяем именно внешний параметр запроса.
				foreach ($app->view->params['navTabs']??[] as $tab) $html.=$tab['content']??'';
				preg_match_all('~jQuery\.get\(("[^\r\n]*?"), function~',$html,$matches);
				$this->assertCount($requests,$matches[1],$id);
				foreach ($matches[1] as $encoded) {
					parse_str(parse_url(json_decode($encoded,true),PHP_URL_QUERY),$query);
					$this->assertSame((string)$show,$query['showArchived']??null,$id);
				}
			}
		} finally {
			Event::off(DynaGridWidget::class,DynaGridWidget::EVENT_BEFORE_RUN,$skip);
			Event::off(ShowArchivedWidget::class,ShowArchivedWidget::EVENT_BEFORE_RUN,$record);
			$app->controller=$controller;
			$app->request->setQueryParams($before);
			$app->view->params=$viewParams;
			ShowArchivedWidget::$defaultValue=$archive;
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
