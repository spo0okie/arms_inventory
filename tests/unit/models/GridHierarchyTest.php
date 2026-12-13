<?php

namespace tests\unit\models;

use app\controllers\MaintenanceJobsController;
use app\controllers\ServicesController;
use app\components\DynaGridWidget;
use app\generation\ModelFactory;
use app\models\Comps;
use app\models\MaintenanceJobs;
use app\models\MaintenanceJobsSearch;
use app\models\Places;
use app\models\Segments;
use app\models\Services;
use app\models\Techs;
use app\models\Users;
use app\modules\schedules\models\Schedules;
use app\tests\_support\GridQueryCountTrait;
use Codeception\Test\Unit;
use Yii;
use yii\base\Event;
use yii\db\Transaction;

/** Проверяет общую подготовку иерархий и связей видимых колонок на сервисах, заданиях и ОС. */
class GridHierarchyTest extends Unit
{
	use GridQueryCountTrait;

	private Transaction $transaction;
	private ServicesController $controller;
	private MaintenanceJobsController $jobs;
	private array $params;
	private array $viewParams;
	private string $prefix;

	/** Изолируем ветвь от демонстрационных данных и перехватываем параметры обеих форм дерева. */
	protected function _before(): void
	{
		$this->transaction=Yii::$app->db->beginTransaction();
		$this->params=Yii::$app->request->queryParams;
		$this->viewParams=Yii::$app->view->params;
		$this->prefix=uniqid('tree');
		$this->controller=new class('services',Yii::$app) extends ServicesController {
			/** Параметры основного списка и дерева. */
			public function render($view,$params=[]) { return $params; }

			/** Параметры асинхронной вкладки. */
			public function renderAjax($view,$params=[]) { return $params; }
		};
		$this->jobs=new class('maintenance-jobs',Yii::$app) extends MaintenanceJobsController {
			/** Получаем настоящий провайдер дерева до рендера. */
			public function render($view,$params=[]) { return $params; }

			/** Получаем параметры вкладки отдельной ветви. */
			public function renderAjax($view,$params=[]) { return $params; }
		};
		Yii::$app->request->setQueryParams([]);
	}

	/** Не оставляем в следующем тесте ни параметры вкладки, ни временные модели. */
	protected function _after(): void
	{
		$this->transaction->rollBack();
		Yii::$app->request->setQueryParams($this->params);
		Yii::$app->view->params=$this->viewParams;
		Yii::$app->response->headers->remove('X-Pagination-Total-Count');
		Services::invalidateAllItemsCache();
		MaintenanceJobs::invalidateAllItemsCache();
		Places::invalidateAllItemsCache();
	}

	/** Уникальный префикс позволяет выбирать всю созданную иерархию фильтром имени. */
	private function service(string $name,?Services $parent=null,array $fields=[]): Services
	{
		return ModelFactory::create(Services::class,['empty'=>true,'overrides'=>$fields+[
			'name'=>$this->prefix.$name,'parent_id'=>$parent?->id,'archived'=>0,'is_service'=>1,
		]]);
	}

	/** Применяем ту же подготовку страницы, что и при выводе выбранных колонок DynaGrid. */
	private function rows(array $page,?array $visible=null): array
	{
		$rows=$page['dataProvider']->getModels();
		if (!$rows) return [];
		$view=reset($rows) instanceof MaintenanceJobs ? 'maintenance-jobs' : 'services';
		$columns=require Yii::getAlias("@app/views/$view/columns.php");
		foreach ($visible??Services::$defaultColumns as $field) {
			if (isset($columns[$field]['preparePage'])) $columns[$field]['preparePage']($rows);
		}
		return $rows;
	}

	/** Создаёт операцию с заданным положением в дереве и обычным или наследуемым описанием. */
	private function job(string $name,?MaintenanceJobs $parent=null,array $fields=[]): MaintenanceJobs
	{
		return ModelFactory::create(MaintenanceJobs::class,['empty'=>true,'overrides'=>$fields+[
			'name'=>$this->prefix.$name,'parent_id'=>$parent?->id,'archived'=>0,'description'=>'{{PARENT}}',
		]]);
	}

	/** Скрытые колонки не загружают объекты и расписания. Родители за пределами вкладки нужны для текста. */
	public function testJobVisibleColumns(): void
	{
		$schedule=ModelFactory::create(Schedules::class,['empty'=>true]);
		$outside=$this->job('Parent',null,['description'=>'текст','schedules_id'=>$schedule->id]);
		$root=$this->job('Root',$outside);
		$child=$this->job('Child',$root,['description'=>'вложенный {{PARENT}}']);
		$page=$this->jobs->actionChildrenTree($root->id);
		$rows=$this->rows($page,['name']);
		$this->assertEquals([$root->id,$child->id],array_column($rows,'id'));
		foreach (['schedule','comps','services','techs'] as $field) {
			$this->assertFalse($rows[0]->isRelationPopulated($field),$field);
		}
		$this->rows($page,['descriptionRecursive']);
		$this->assertTrue($rows[0]->isRelationPopulated('parent'));
		$this->assertSame('вложенный текст',$rows[1]->descriptionRecursive);
		$parent=$rows[0]->parent;
		$this->rows($page,['schedule']);
		$this->assertTrue($rows[1]->parent===$rows[0] && $rows[0]->parent===$parent);
		$this->assertTrue($parent->isRelationPopulated('schedule'));
		$this->assertEquals($schedule->id,$rows[1]->scheduleRecursive->id);
		$this->assertFalse($rows[0]->isRelationPopulated('services'));
		$this->rows($page,['objects']);
		$this->assertTrue($rows[0]->isRelationPopulated('services'));
		$this->assertFalse($parent->isRelationPopulated('services'));
	}

	/** Описание по дням загружается и для унаследованного задания за границей страницы. */
	public function testJobScheduleDescription(): void
	{
		$base=ModelFactory::create(Schedules::class,['empty'=>true]);
		$ids=[];
		for ($i=0;$i<10;$i++) {
			$schedule=ModelFactory::create(Schedules::class,['empty'=>true,'overrides'=>[
				'parent_id'=>$base->id,'description'=>null,
			]]);
			$parent=$this->job("Parent$i",null,['schedules_id'=>$schedule->id]);
			$ids[]=$this->job("Child$i",$parent)->id;
		}
		$counts=[];
		foreach ([1,10] as $size) {
			$rows=MaintenanceJobs::findAll(array_slice($ids,0,$size));
			$this->assertCount($size,$rows);
			$counts[]=$this->queryCount(fn()=>$this->prepareGridColumns('views/maintenance-jobs',$rows,['schedule']));
			$this->assertSame(0,$this->queryCount(function () use ($rows) {
				foreach ($rows as $row) {
					$selected=$row->scheduleRecursive;
					$this->assertFalse($selected->isAcl);
					$this->assertNotEmpty($selected->workTimeDescription);
					$this->assertSame('job',$selected->providingMode);
				}
			}));
		}
		$this->assertSame($counts[0],$counts[1]);
	}

	/** Ошибка фильтра не расширяет ветвь и не открывает архив. */
	public function testJobInvalidFilter(): void
	{
		$root=$this->job('Root');
		$active=$this->job('Active',$root);
		$this->job('Hidden',$root,['archived'=>1]);
		$this->job('Other');
		Yii::$app->request->setQueryParams(['MaintenanceJobsSearch'=>['schedules_id'=>'invalid']]);
		$rows=$this->rows($this->jobs->actionChildrenTree($root->id),['name']);
		$this->assertEquals([$root->id,$active->id],array_column($rows,'id'));
	}

	/** Полное дерево и вкладка одинаково учитывают архив, включая недоступного по фильтру родителя. */
	public function testJobArchive(): void
	{
		$root=$this->job('Root');
		$active=$this->job('Active',$root);
		$hidden=$this->job('Hidden',$root,['archived'=>1]);
		$this->job('Other');
		Yii::$app->request->setQueryParams(['showArchived'=>1,'MaintenanceJobsSearch'=>['name'=>$this->prefix]]);
		$tree=$this->jobs->actionIndexTree();
		$this->assertEquals(3,$tree['switchArchivedCount']);
		$this->assertCount(4,$tree['dataProvider']->getModels());
		$rows=$this->rows($this->jobs->actionChildrenTree($root->id),['name']);
		$this->assertEquals([$root->id,$active->id,$hidden->id],array_column($rows,'id'));
		Yii::$app->request->setQueryParams(['MaintenanceJobsSearch'=>['name'=>$hidden->name]]);
		$this->assertEquals(0,$this->jobs->actionIndexTree()['switchArchivedCount']);
	}

	/** Поиск по ID задаёт непосредственную связь и не требует совпадения ID с текстом. */
	public function testJobScheduleId(): void
	{
		$schedule=ModelFactory::create(Schedules::class,['empty'=>true,'overrides'=>['name'=>'monthly']]);
		$root=$this->job('Root',null,['schedules_id'=>$schedule->id]);
		$this->job('Child',$root);
		$provider=(new MaintenanceJobsSearch())->search(['MaintenanceJobsSearch'=>['schedules_id'=>$schedule->id]]);
		$this->assertEquals([$root->id],$provider->keys);
	}

	/** Текст расписания наследуется до переопределения. Поиск работает и при скрытой колонке. */
	public function testJobScheduleFilter(): void
	{
		$first=ModelFactory::create(Schedules::class,['empty'=>true,'overrides'=>['description'=>'еженедельно']]);
		$second=ModelFactory::create(Schedules::class,['empty'=>true,'overrides'=>['name'=>'monthly']]);
		$root=$this->job('Root',null,['schedules_id'=>$first->id]);
		$child=$this->job('Child',$root);
		$other=$this->job('Other',$child,['schedules_id'=>$second->id]);
		$leaf=$this->job('Leaf',$other);
		$empty=$this->job('Empty');
		foreach (['еженедельно'=>[$root->id,$child->id],'monthly'=>[$other->id,$leaf->id],'-'=>[$empty->id]] as $text=>$expected) {
			Yii::$app->request->setQueryParams(['MaintenanceJobsSearch'=>['name'=>$this->prefix,'schedule'=>$text]]);
			$provider=(new MaintenanceJobsSearch())->search(Yii::$app->request->queryParams);
			$this->assertEqualsCanonicalizing($expected,$provider->keys);
			$this->assertEquals(count($expected),$provider->totalCount);
			$this->assertFalse($provider->getModels()[0]->isRelationPopulated('schedule'));
			// Если корень не совпал, вложенные задания в дереве не показываются.
			$page=$this->jobs->actionIndexTree();
			$this->assertEquals($text==='monthly' ? 0 : count($expected),$page['switchArchivedCount']);
			$branch=$this->rows($this->jobs->actionChildrenTree($root->id),['name']);
			$this->assertEquals($text==='еженедельно' ? $expected : [],array_column($branch,'id'));
		}
	}

	/** Читаем все расписания после подготовки. Число запросов зависит от глубины, но не от ширины. */
	private function readJobs(MaintenanceJobs $root,int $count): void
	{
		$rows=$this->rows($this->jobs->actionChildrenTree($root->id),['schedule','descriptionRecursive']);
		$this->assertCount($count,$rows);
		foreach ($rows as $item) {
			$this->assertEquals($root->schedules_id,$item->scheduleRecursive->id);
			$this->assertSame('общий текст',$item->descriptionRecursive);
		}
	}

	/** Унаследованное расписание и текст не должны запрашиваться заново для каждого задания. */
	public function testJobQueryGrowth(): void
	{
		$schedule=ModelFactory::create(Schedules::class,['empty'=>true,'overrides'=>['name'=>$this->prefix]]);
		$fields=['schedules_id'=>$schedule->id,'description'=>'общий текст'];
		$small=$this->job('Small',null,$fields);
		$large=$this->job('Large',null,$fields);
		$this->job('Single',$small);
		for ($i=0;$i<10;$i++) $this->job('Leaf'.$i,$large);
		$this->readJobs($small,2);
		$this->readJobs($large,11);
		$queries=$this->queryCount(fn()=>$this->readJobs($small,2));
		$this->assertGreaterThan(0,$queries);
		$this->assertSame($queries,$this->queryCount(fn()=>$this->readJobs($large,11)));
	}

	/** Подзапрос поддерживает псевдоним основной таблицы, пересечение ветвей и отбор по родителю. */
	public function testTreeIdsWithAlias(): void
	{
		$root=$this->job('Root');
		$child=$this->job('Child',$root);
		$leaf=$this->job('Leaf',$child);
		$source=MaintenanceJobs::find()->alias('j')->where(['like','j.name',$this->prefix]);
		$ids=MaintenanceJobs::treeIds([$root->id,$child->id],$source)->orderBy('id')->column();
		$this->assertEquals([$root->id,$child->id,$leaf->id],$ids);
		$source->andWhere(['<>','j.id',$child->id]);
		$this->assertEquals([$root->id],MaintenanceJobs::treeIds(source:$source)->column());
		$this->assertNull($source->select);
	}

	/** Ссылку можно назвать как поле, загрузчик или наследуемое свойство. Сбор вниз остаётся явным. */
	public function testColumnAliases(): void
	{
		$root=$this->job('Root');
		$child=$this->job('Child',$root);
		$columns=MaintenanceJobs::withGridRelations(['serviceRecursive','reqs_ids','childrenRecursive']);
		$this->assertArrayNotHasKey('preparePage',$columns['childrenRecursive']??[]);
		$columns['serviceRecursive']['preparePage']([$child]);
		$this->assertTrue($child->isRelationPopulated('service'));
		$this->assertTrue($child->parent->isRelationPopulated('service'));
		$this->assertArrayHasKey('reqs_ids',$columns);
		$columns['reqs_ids']['preparePage']([$child]);
		$this->assertTrue($child->parent->isRelationPopulated('reqs'));
	}

	/** Подключение подготовки не должно переставлять короткие и полные определения колонок. */
	public function testGridOrder(): void
	{
		$columns=['name','schedule','objects'=>['attribute'=>'objects'],'descriptionRecursive','updated_at'];
		$grid=new DynaGridWidget();
		$keys=array_keys($grid->setColumnKeys($columns));
		$this->assertSame($keys,array_keys($grid->setColumnKeys(MaintenanceJobs::withGridRelations($columns))));
		$partial=MaintenanceJobs::withGridRelations($columns,['schedule']);
		$this->assertSame($keys,array_keys($grid->setColumnKeys($partial)));
		$this->assertArrayHasKey('preparePage',$partial['schedule']);
		$this->assertArrayNotHasKey('preparePage',$partial['descriptionRecursive']);
	}

	/** У корневого сервиса getParentService возвращает null. Передавать его в findWith нельзя. */
	public function testParentAsColumn(): void
	{
		$root=$this->service('Root');
		$child=$this->service('Child',$root);
		$columns=Services::withGridRelations(['parent_id']);
		$columns['parent_id']['preparePage']([$root,$child]);
		$this->assertNull($root->parentService);
		$this->assertTrue($child->parentService===$root);
	}

	/** Путь с точкой догружает только недостающий уровень и сохраняет экземпляр связи. */
	public function testNestedPathReusesLoadedModels(): void
	{
		$segment=ModelFactory::create(Segments::class,['empty'=>true]);
		$root=$this->service('Root',null,['segment_id'=>$segment->id]);
		$root->populateRelation('segment',$segment);
		$empty=$this->service('Empty');
		$empty->populateRelation('segment',null);
		$page=['dataProvider'=>new \yii\data\ArrayDataProvider(['allModels'=>[$root,$empty]])];
		$this->rows($page,['segment']);
		$this->assertTrue($root->segment===$segment);
		$this->assertTrue($segment->isRelationPopulated('marker'));
		$this->assertSame(0,$this->queryCount(fn()=>$this->rows($page,['segment'])));
	}

	/** Для ОС достаточно ближайшего сегмента, даже если у сервиса есть ещё один предок. */
	public function testComputerStopsAtAssignedSegment(): void
	{
		$top=$this->service('Top');
		$segment=ModelFactory::create(Segments::class,['empty'=>true]);
		$parent=$this->service('Parent',$top,['segment_id'=>$segment->id]);
		$comp=ModelFactory::create(Comps::class,['empty'=>true]);
		$this->service('Single',$parent,['comps_ids'=>[$comp->id]]);
		$os=Comps::findOne($comp->id);
		Comps::loadSegments([$os]);
		$service=$os->services[0];
		$this->assertEquals($segment->id,$service->segmentRecursive->id);
		$this->assertTrue($service->segmentRecursive->isRelationPopulated('marker'));
		$this->assertFalse($service->parentService->isRelationPopulated('parentService'));
	}

	/** Наследуем данные извне ветви, а площадки собираем и со скрытых потомков в порядке связи. */
	public function testBranchInheritanceAndSites(): void
	{
		$segment=ModelFactory::create(Segments::class,['empty'=>true]);
		$user=ModelFactory::create(Users::class,['empty'=>true]);
		$schedule=ModelFactory::create(Schedules::class,['empty'=>true]);
		$parent=$this->service('Parent',null,[
			'segment_id'=>$segment->id,'responsible_id'=>$user->id,'support_schedule_id'=>$schedule->id,
		]);
		$root=$this->service('Root',$parent);
		// Алфавитный порядок строк обратен порядку создания и связи children.
		$sites=$children=[];
		foreach (['Z','A','Hidden'] as $name) {
			$site=ModelFactory::create(Places::class,['empty'=>true]);
			$sites[]=$site->id;
			$child=$this->service($name,$root,['places_id'=>$site->id,'archived'=>(int)($name==='Hidden')]);
			$children[$name]=$child->id;
		}
		Yii::$app->request->setQueryParams([]);
		$rows=$this->rows($this->controller->actionChildrenTree($root->id));
		$this->assertEquals([$root->id,$children['A'],$children['Z']],array_column($rows,'id'));
		$this->assertEquals(3,Yii::$app->response->headers->get('X-Pagination-Total-Count'));
		$this->assertEquals($sites,array_keys($rows[0]->sitesRecursive));
		$this->assertEquals($segment->id,$rows[1]->segmentRecursive->id);
		$this->assertEquals($user->id,$rows[1]->responsibleRecursive->id);
		$this->assertEquals($schedule->id,$rows[1]->supportScheduleRecursive->id);

		Yii::$app->request->setQueryParams(['ServicesSearch'=>['name'=>$root->name]]);
		$filtered=$this->rows($this->controller->actionChildrenTree($root->id));
		$this->assertEquals([$root->id],array_column($filtered,'id'));
		$this->assertEquals($sites,array_keys($filtered[0]->sitesRecursive));
		// Потомок без своего родителя не превращается в корень при фильтрации.
		Yii::$app->request->setQueryParams(['ServicesSearch'=>['name'=>$this->prefix.'Z']]);
		$this->assertSame([],$this->rows($this->controller->actionChildrenTree($root->id)));
	}

	/** Ошибка фильтра не расширяет ветвь до соседних корней. У одноимённых детей порядок по ID. */
	public function testBranchScopeWithInvalidFilter(): void
	{
		$root=$this->service('Root');
		$first=$this->service('Same',$root);
		$second=$this->service('Same',$root);
		$this->service('Other');
		Yii::$app->request->setQueryParams(['ServicesSearch'=>['responsible_id'=>'invalid']]);
		$rows=$this->rows($this->controller->actionChildrenTree($root->id),['name']);
		$this->assertEquals([$root->id,$first->id,$second->id],array_column($rows,'id'));
	}

	/** Архив и число альтернативных строк согласованы у дерева, вкладки и плоского списка. */
	public function testArchiveAndCounts(): void
	{
		$root=$this->service('Root');
		$child=$this->service('Child',$root);
		$hidden=$this->service('Hidden',$root,['archived'=>1]);
		$params=['ServicesSearch'=>['name'=>$this->prefix]];
		Yii::$app->request->setQueryParams($params);
		$flat=$this->controller->actionIndex();
		$this->assertEquals([$root->id],$flat['dataProvider']->keys);
		$this->assertEquals(2,$flat['switchParentCount']);
		$this->assertEquals(1,$flat['switchArchivedCount']);
		$tree=$this->controller->actionIndexTree();
		$this->assertEquals(3,$tree['switchArchivedCount']);
		$this->assertEquals([$root->id,$child->id],array_column($this->rows($tree),'id'));

		Yii::$app->request->setQueryParams($params+['showArchived'=>1]);
		$tree=$this->controller->actionIndexTree();
		$all=[$root->id,$child->id,$hidden->id];
		$this->assertEquals($all,array_column($this->rows($tree),'id'));
		$this->assertEquals(2,$tree['switchArchivedCount']);
		$this->assertEquals($all,array_column($this->rows($this->controller->actionChildrenTree($root->id)),'id'));
	}

	/** Альтернативные счётчики не должны создавать экземпляры сервисов ради подсчёта строк. */
	public function testSwitchesOnlyLoadDisplayedServices(): void
	{
		$root=$this->service('Root');
		$child=$this->service('Child',$root);
		$this->service('Archived',null,['archived'=>1]);
		Yii::$app->request->setQueryParams(['ServicesSearch'=>['name'=>$this->prefix]]);
		$loaded=[];
		$record=static function ($event) use (&$loaded): void {
			$loaded[]=$event->sender->id;
		};
		Event::on(Services::class,Services::EVENT_AFTER_FIND,$record);
		try {
			$this->controller->actionIndex()['dataProvider']->getModels();
			$this->assertEquals([$root->id],$loaded);
			$loaded=[];
			$this->controller->actionIndexTree()['dataProvider']->getModels();
			// SQL сортирует по имени до того, как treeProvider поставит родителя перед ребёнком.
			$this->assertEquals([$child->id,$root->id],$loaded);
		} finally {
			Event::off(Services::class,Services::EVENT_AFTER_FIND,$record);
		}
	}

	/** Счётчик архива не обещает показать потомка, чей родитель исключён фильтром. */
	public function testTreeCounterExcludesUnreachableRows(): void
	{
		$hidden=$this->service('Hidden',$this->service('Root'),['archived'=>1]);
		Yii::$app->request->setQueryParams(['ServicesSearch'=>['name'=>$hidden->name]]);
		$tree=$this->controller->actionIndexTree();
		$this->assertEquals(0,$tree['switchArchivedCount']);
	}

	/** Поиск по скрытой связи не размножает строки и не требует загрузки остальных колонок. */
	public function testHiddenFilterAndAutomaticChildren(): void
	{
		$first=ModelFactory::create(Comps::class,['empty'=>true,'overrides'=>['name'=>'srv-a']]);
		$second=ModelFactory::create(Comps::class,['empty'=>true,'overrides'=>['name'=>'srv-b']]);
		$root=$this->service('Root');
		$child=$this->service('Child',$root,['comps_ids'=>[$first->id,$second->id]]);
		$params=['ServicesSearch'=>['name'=>$this->prefix,'comps'=>'srv-']];
		Yii::$app->request->setQueryParams($params);
		$flat=$this->controller->actionIndex();
		$rows=$this->rows($flat,['name']);
		$this->assertEquals([$child->id],array_column($rows,'id'));
		$this->assertEquals(0,$flat['switchParentCount']);
		$this->assertFalse($rows[0]->isRelationPopulated('supportSchedule'));
		$this->assertFalse($rows[0]->isRelationPopulated('techs'));
		$this->assertFalse($rows[0]->isRelationPopulated('comps'));
		// Явное отключение дочерних записей важнее автоматического выбора.
		Yii::$app->request->setQueryParams($params+['showChildren'=>0]);
		$flat=$this->controller->actionIndex();
		$this->assertSame([],$flat['dataProvider']->keys);
		$this->assertEquals(1,$flat['switchParentCount']);
	}

	/** Связь arms через comps не должна подменять уже загруженные ОС при перестановке колонок. */
	public function testOverlappingColumns(): void
	{
		$site=ModelFactory::create(Places::class,['empty'=>true]);
		$arm=ModelFactory::create(Techs::class,['empty'=>true,'overrides'=>['places_id'=>$site->id]]);
		$ids=[];
		foreach (['os-a','os-b'] as $name) {
			$ids[]=ModelFactory::create(Comps::class,['empty'=>true,'overrides'=>['name'=>$name,'arm_id'=>$arm->id]])->id;
		}
		$root=$this->service('Root',null,['comps_ids'=>$ids]);
		Yii::$app->request->setQueryParams([]);
		foreach ([['compsAndTechs','sites'],['sites','compsAndTechs']] as [$first,$second]) {
			$page=$this->controller->actionChildrenTree($root->id);
			$row=$this->rows($page,[$first])[0];
			$loaded=$row->comps;
			$this->rows($page,[$second]);
			$this->assertEquals($ids,array_column($row->comps,'id'));
			$this->assertEquals([$arm->id],array_column($row->arms,'id'));
			$this->assertEquals([$site->id],array_keys($row->sitesRecursive));
			$this->assertTrue($loaded===$row->comps,'Повторная загрузка ОС после '.$first);
		}
	}


	/** При выводе значка работ сведения о телефонии и интернете уже подготовлены для площадок. */
	public function testIconUsesLoadedRelations(): void
	{
		$row=$this->service('Job',null,['is_service'=>0]);
		$row->populateRelation('orgPhones',[]);
		$row->populateRelation('orgInets',[]);
		Services::flushCountsCaches();
		$this->assertSame(0,$this->queryCount(function () use ($row) {
			$html=Yii::$app->view->renderFile(Yii::getAlias('@app/views/services/icon.php'),['model'=>$row]);
			$this->assertStringContainsString('service-icon',$html);
		}));
	}

	/** Измеряем путь от запроса вкладки до чтения значений по умолчанию, исключая HTML. */
	private function readBranch(Services $root,int $count): void
	{
		$rows=$this->rows($this->controller->actionChildrenTree($root->id));
		$this->assertCount($count,$rows);
		foreach ($rows as $row) {
			if ($row->treeDepth) $row->getNameWithoutParent();
			// Вложенные шаблоны также обращаются к маркеру сегмента и типу расписания.
			$values=[$row->sitesRecursive,$row->segmentRecursive?->marker,$row->responsibleRecursive,
				$row->supportRecursive,$row->infrastructureSupportRecursive,$row->infrastructureResponsibleRecursive,
				$row->providingScheduleRecursive?->isAcl,$row->supportScheduleRecursive?->isAcl,$row->comps,$row->techs];
		}
	}

	/** Добавление одинаково заполненных листьев на одном уровне не требует новых пакетов SQL. */
	public function testBranchQueryGrowth(): void
	{
		$fields=[
			'segment_id'=>ModelFactory::create(Segments::class,['empty'=>true])->id,
			'support_schedule_id'=>ModelFactory::create(Schedules::class,[
				'empty'=>true,'overrides'=>['name'=>$this->prefix],
			])->id,
		];
		// Используем разные корни, чтобы прежняя коллекция children не осталась в findLoaded().
		$smallRoot=$this->service('Small',null,$fields);
		$largeRoot=$this->service('Large',null,$fields);
		$this->service('Single',$smallRoot);
		for ($i=0;$i<10;$i++) $this->service('Leaf'.$i,$largeRoot);
		Yii::$app->request->setQueryParams([]);
		// Прогреваем метаданные Yii и оба корня до замера.
		$this->readBranch($smallRoot,2);
		$this->readBranch($largeRoot,11);
		$small=$this->queryCount(fn()=>$this->readBranch($smallRoot,2));
		$this->assertGreaterThan(0,$small);
		$this->assertSame($small,$this->queryCount(fn()=>$this->readBranch($largeRoot,11)));
	}
}
