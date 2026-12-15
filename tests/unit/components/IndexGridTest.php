<?php

namespace tests\unit\components;

use app\components\DynaGridWidget;
use app\components\ShowArchivedWidget;
use app\helpers\ModelHelper;
use app\helpers\QueryHelper;
use app\helpers\StringHelper;
use app\models\CompsSearch;
use app\models\Contracts;
use app\models\Currency;
use app\models\Materials;
use app\models\MaterialsUsages;
use app\models\NetIps;
use app\models\Segments;
use app\models\Services;
use app\models\SoftVersionTagRule;
use Codeception\Test\Unit;
use Yii;
use yii\data\ArrayDataProvider;
use yii\grid\ActionColumn;
use yii\grid\SerialColumn;
use yii\helpers\Html;
use yii\helpers\Url;

/** Проверяет действия, раскладки и постраничные итоги общего списка. */
class IndexGridTest extends Unit
{
	/** Подпись принадлежит колонке, доступность поиска определяется полем ввода. */
	public function testFilterHints(): void
	{
		$model=new CompsSearch();
		$grid=new DynaGridWidget(['id'=>'test-filter-hints','model'=>$model,'filterModel'=>$model]);
		// В ячейке список сегментов, в фильтре вводят текст без выбора ID.
		$searchModel=$model;
		$columns=require Yii::getAlias('@app/views/comps/columns.php');
		$segment=$grid->defaultColumn('segments',$columns['segments']);
		$this->assertSame('segmentName',$segment['filterAttribute']);
		$this->assertNull($segment['filter']??null);
		$label=html_entity_decode($segment['label']);
		$this->assertStringContainsString('Сегменты',$label);
		$this->assertStringContainsString('Введите название сегмента',$label);
		$this->assertStringNotContainsString('Можно делать сложные запросы',$label);
		$hint=strip_tags(explode('<ul>',QueryHelper::$stringSearchHint)[0]);
		$this->assertStringContainsString($hint,$grid->defaultColumn('name')['label']);
		$this->assertStringNotContainsString($hint,$grid->defaultColumn('name',['filter'=>false])['label']);
		$this->assertStringNotContainsString($hint,$grid->defaultColumn('name',['filterAttribute'=>'unavailable'])['label']);
	}

	/** Размер страницы провайдера задаёт номера строк, а действия используют ключи этих строк. */
	public function testProviderPaginationAndFixedColumns(): void
	{
		$provider=new ArrayDataProvider([
			'allModels'=>[['id'=>41],['id'=>42],['id'=>43]],'key'=>'id','sort'=>false,
			'pagination'=>['pageSize'=>2,'page'=>1,'route'=>'test/index'],
		]);
		// Вторая страница содержит только третью запись. У служебных колонок нет атрибута модели.
		$html=DynaGridWidget::widget([
			'id'=>'test-provider-pagination','storage'=>DynaGridWidget::TYPE_SESSION,
			'model'=>new Currency(),'dataProvider'=>$provider,'useProviderPageSize'=>true,'docsPanel'=>false,
			'columns'=>[
				'serial'=>['class'=>SerialColumn::class,'order'=>DynaGridWidget::ORDER_FIX_LEFT],
				'id'=>['format'=>'integer','value'=>'id'],
				'actions'=>['class'=>ActionColumn::class,'template'=>'{view}','order'=>DynaGridWidget::ORDER_FIX_RIGHT,
					'urlCreator'=>static fn($action,$row,$key)=>"/test/$action/$key"],
			],
		]);
		$dom=new \DOMDocument();
		$dom->loadHTML($html,LIBXML_NOERROR|LIBXML_NOWARNING);
		$xpath=new \DOMXPath($dom);
		// Ширина служебных колонок привязана к имени, даже если изменилось число полей между ними.
		$this->assertSame('serial',$xpath->evaluate('string(//thead/tr[1]/th[1]/@data-resizable-column-id)'));
		$this->assertSame('actions',$xpath->evaluate('string(//thead/tr[1]/th[last()]/@data-resizable-column-id)'));
		$this->assertCount(1,$xpath->query('//tbody/tr[@data-key]'));
		$this->assertSame('3',$xpath->evaluate('normalize-space(//tbody/tr/td[1])'));
		$this->assertSame('43',$xpath->evaluate('normalize-space(//tbody/tr/td[2])'));
		$this->assertSame('/test/view/43',$xpath->evaluate('string(//tbody/tr/td[3]//a/@href)'));
	}

	/** Фильтры и зависимые блоки страницы должны обновляться одним PJAX-запросом. */
	public function testIndexPjaxContainer(): void
	{
		$controller=Yii::$app->controller;
		$previous=Url::previous();
		try {
			foreach (ModelHelper::getModelClasses() as $class) {
				if (!($class::$indexPjax??false) && $class!==NetIps::class) continue;
				$id=StringHelper::class2Id($class);
				[$page]=Yii::$app->createController($id.'/index');
				Yii::$app->controller=$page;
				$page->action=$page->createAction('index');
				$search=$class.'Search';
				$params=['model'=>new $class(),'dataProvider'=>new ArrayDataProvider(['allModels'=>[]])];
				if (class_exists($search)) $params['searchModel']=new $search();
				// Даже при двух таблицах подсказка должна исчезнуть со следующим результатом.
				if ($class===NetIps::class) $params['networkProvider']=new ArrayDataProvider(['allModels'=>[]]);
				$html=$page->renderPartial($class===NetIps::class?'index':'/layouts/index',$params);
				$dom=new \DOMDocument();
				$dom->loadHTML($html,LIBXML_NOERROR|LIBXML_NOWARNING);
				$xpath=new \DOMXPath($dom);
				$container='//*[@data-pjax-container]';
				$this->assertCount(1,$xpath->query($container),$class);
				$grid=DynaGridWidget::resolveGridId($class);
				if (isset($params['searchModel']))
					$this->assertCount(1,$xpath->query($container.'//tr[@id="'.$grid.'-filters"]'),$class);
				if (isset($params['searchModel']) && $params['searchModel']->hasAttribute('archived'))
					$this->assertCount(1,$xpath->query($container.'//input[@id="showArchivedSwitchWidget"]'),$class);
				if ($class===NetIps::class)
					$this->assertCount(1,$xpath->query($container.'//*[@data-doc-anchor="matching-network"]'));
			}
		} finally {
			Yii::$app->controller=$controller;
			Url::remember($previous);
		}
	}

	/** Без Search и первой строки общий шаблон всё равно получает подписи из модели. */
	public function testEmptyListWithoutSearch(): void
	{
		$controller=Yii::$app->controller;
		$previous=Url::previous();
		try {
			$model=new SoftVersionTagRule();
			[$rules]=Yii::$app->createController('soft-version-tag-rule/index');
			Yii::$app->controller=$rules;
			$rules->action=$rules->createAction('index');
			// Пустой провайдер не зависит от наполнения тестовой базы.
			$html=$rules->renderPartial('/layouts/index',[
				'model'=>$model,'dataProvider'=>new ArrayDataProvider(['allModels'=>[]]),
			]);
			$this->assertStringContainsString($model->getAttributeLabel('soft_ids'),strip_tags($html));
			$this->assertStringContainsString($model::$addButtonText,strip_tags($html));
		} finally {
			Yii::$app->controller=$controller;
			Url::remember($previous);
		}
	}

	/** Без параметра URL и общий, и локальные шаблоны обязаны показать итоговый режим поиска. */
	public function testArchiveSearchToolbar(): void
	{
		$app=Yii::$app;
		$before=$app->request->queryParams;
		$controller=$app->controller;
		$previous=Url::previous();
		$archive=ShowArchivedWidget::$defaultValue;
		$viewParams=$app->view->params;
		$pages=['schedules/scheduled-access/index'=>\app\modules\schedules\models\SchedulesAclSearch::class,
			'techs/arms'=>\app\models\TechsSearch::class,'services/index-tree'=>\app\models\ServicesSearch::class];
		foreach (ModelHelper::getModelClasses() as $class) {
			$id=StringHelper::class2Id($class);
			$search=$class.'Search';
			if (!is_file(Yii::getAlias('@app/views/'.$id.'/columns.php')) || !class_exists($search)) continue;
			if ((new $search())->canSetProperty('archived')) $pages[$id.'/index']=$search;
		}
		$errors=[];
		try {
			$app->request->setQueryParams([]);
			foreach ($pages as $route=>$search) {
				[$page,$action]=$app->createController($route);
				$app->controller=$page;
				$page->action=$page->createAction($action);
				$class=get_parent_class($search);
				$view=is_file($page->getViewPath().'/index.php')?'index':'/layouts/index';
				foreach ([false,true] as $show) {
					$html=$page->renderPartial($view,[
						'model'=>new $class(),'searchModel'=>new $search(['archived'=>$show]),
						'dataProvider'=>new ArrayDataProvider(['allModels'=>[]]),'switchArchivedCount'=>0,
						'tree'=>$action==='index-tree','switchParentCount'=>0,'showComponents'=>false,'componentDelta'=>0,
						'networkProvider'=>null,
					]);
					if (preg_match_all('~<input\b[^>]*id="showArchivedSwitchWidget"[^>]*>~',$html,$matches)!==1
						|| str_contains($matches[0][0],' checked')!==$show) $errors[]=$route.' archived='.(int)$show;
				}
			}
		} finally {
			$app->controller=$controller;
			$app->request->setQueryParams($before);
			$app->view->params=$viewParams;
			ShowArchivedWidget::$defaultValue=$archive;
			Url::remember($previous);
		}
		$this->assertEmpty($errors,implode("\n",$errors));
	}

	/** Доступность создания и архива на пустой странице определяется контроллером и моделью. */
	public function testIndexToolbar(): void
	{
		$request=Yii::$app->request;
		$params=$request->queryParams;
		$controller=Yii::$app->controller;
		$previous=Url::previous();
		$archive=ShowArchivedWidget::$defaultValue;
		try {
			foreach (ModelHelper::getModelClasses() as $class) {
				$id=StringHelper::class2Id($class);
				$path=Yii::getAlias('@app/views/'.$id);
				if (!is_file($path.'/columns.php') || is_file($path.'/index.php')) continue;
				[$page]=Yii::$app->createController($id.'/index');
				$search=$class.'Search';
				$model=new $class();
				$disabled=in_array('create',$page->disabledActions(),true);
				$archiveOnly=!class_exists($search) && $model->hasAttribute('archived');
				if (!$disabled && !$archiveOnly) continue;

				Yii::$app->controller=$page;
				$page->action=$page->createAction('index');
				$data=['model'=>$model,'dataProvider'=>new ArrayDataProvider(['allModels'=>[]])];
				if (class_exists($search)) $data['searchModel']=new $search();
				// Без Search контроллер фильтрует архив непосредственно по showArchived.
				foreach ($archiveOnly ? [0,1] : [0] as $show) {
					$request->setQueryParams(['showArchived'=>$show]);
					$html=$page->renderPartial('/layouts/index',$data);
					if ($disabled) $this->assertStringNotContainsString('href="'.Url::to(["/$id/create"]).'"',$html,$class);
					if (!$archiveOnly) continue;
					$this->assertSame(1,preg_match('~<input\b[^>]*id="showArchivedSwitchWidget"[^>]*>~',$html,$match),$class);
					$this->assertSame((bool)$show,str_contains($match[0],' checked'),$class);
				}
			}
		} finally {
			Yii::$app->controller=$controller;
			$request->setQueryParams($params);
			Url::remember($previous);
			ShowArchivedWidget::$defaultValue=$archive;
		}
	}

	/** Поиск с главной и возврат из карточки сохраняют ФИО в видимых полях и остальные параметры. */
	public function testUsersNameFilters(): void
	{
		$request=Yii::$app->request;
		$controller=Yii::$app->controller;
		$params=$request->queryParams;
		$url=$request->url;
		$previous=Url::previous();
		$cache=DynaGridWidget::$visibleColumnsCache;
		$instance=DynaGridWidget::$instance;
		try {
			[$users]=Yii::$app->createController('users/index');
			Yii::$app->controller=$users;
			$users->layout=false;
			// Отдельно проверяем явно заполненное второе поле и обе скрытые колонки.
			foreach ([
				[['Ename'],[],['Ename'=>'name']],
				[['shortName'],[],['shortName'=>'name']],
				[['shortName','Ename'],[],['shortName'=>'name','Ename'=>'name']],
				[['shortName','Ename'],['Ename'=>'full'],['shortName'=>'name','Ename'=>'full']],
				[[],[],[]],
			] as [$columns,$input,$expected]) {
				DynaGridWidget::$visibleColumnsCache['users-index']=array_map(
					static fn($field)=>hash('crc32',$field),array_merge(['Login'],$columns)
				);
				$other=['Login'=>'test-login'];
				$request->setQueryParams(['UsersSearch'=>$input+['shortName'=>'name']+$other,'sort'=>'Login']);
				$users->runAction('index');
				$this->assertEquals($expected+$other,$request->get('UsersSearch'));
				parse_str(parse_url(Url::previous(),PHP_URL_QUERY)??'',$back);
				$this->assertEquals($expected+$other,$back['UsersSearch']??null);
				$this->assertSame('Login',$back['sort']??null);
			}
		} finally {
			Yii::$app->controller=$controller;
			$request->setQueryParams($params);
			$request->setUrl($url);
			Url::remember($previous);
			DynaGridWidget::$visibleColumnsCache=$cache;
			DynaGridWidget::$instance=$instance;
		}
	}

	/** Список с обязательной родительской записью ведёт к её выбору и не предлагает прямое создание. */
	public function testCreateFromParent(): void
	{
		$original=Yii::$app->controller;
		try {
			foreach (ModelHelper::getModelClasses() as $class) {
				if (!isset($class::$indexCreateFrom)) continue;
				$id=StringHelper::class2Id($class);
				[$controller]=Yii::$app->createController($id.'/index');
				Yii::$app->controller=$controller;
				$controller->layout=false;
				$html=$controller->runAction('index');
				$parent=StringHelper::class2Id($class::$indexCreateFrom['model']);
				$this->assertStringContainsString('href="'.Url::to(["/$parent/index"]).'"',$html,$class);
				$this->assertStringContainsString(Html::encode($class::$indexCreateFrom['hint']),$html,$class);
				$this->assertStringNotContainsString('href="'.Url::to(["/$id/create"]).'"',$html,$class);
			}
		} finally {
			Yii::$app->controller=$original;
		}
	}

	/** Счётчики ведут на свои вкладки и не загружают коллекции даже при нулевом результате. */
	public function testSegmentCountLinks(): void
	{
		$columns=require Yii::getAlias('@app/views/segments/columns.php');
		// Две строки для проверки кэша есть даже при пустом справочнике.
		[$segment,$next]=Segments::find()->withQuery('SELECT -1 AS id UNION ALL SELECT -2','segments')->all();
		$segment=Segments::find()->one()??$segment;
		foreach (['services','networks'] as $tab) {
			$value=$columns[$tab.'_count']['value'];
			$url=['/segments/view','id'=>$segment->id,'tab'=>$tab];
			$this->assertSame(Html::a($segment->getRelation($tab)->count(),$url),$value($segment));
			$this->assertFalse($segment->isRelationPopulated($tab));
			// Если коллекцию уже подготовили для отображения, используем именно её.
			$segment->populateRelation($tab,[]);
			$this->assertSame(Html::a(0,$url),$value($segment));
		}
		$segment->populateRelation('services',[new Services(),new Services()]);
		$this->assertSame('2',strip_tags($columns['services_count']['value']($segment)));

		// Подсчёт для первой строки уже охватывает все сегменты.
		$db=Yii::$app->db;
		$profiling=$db->enableProfiling;
		$db->enableProfiling=true;
		try {
			$before=Yii::getLogger()->getDbProfiling()[0];
			foreach (['services_count','networks_count'] as $name) {
				$this->assertSame('0',strip_tags($columns[$name]['value']($next)));
			}
			$this->assertSame($before,Yii::getLogger()->getDbProfiling()[0]);
		} finally {
			$db->enableProfiling=$profiling;
		}
	}

	/** Итоги документа используют валюты его строк. Суммы в разных валютах не взаимозачитываются. */
	public function testContractPageTotals(): void
	{
		$columns=require Yii::getAlias('@app/views/contracts/columns.php');
		$rows=[];
		// Одинаковые символы не означают, что это одна валюта.
		foreach ([[2,50,5],[1,1000,100],[2,-50,0],[1,30,3]] as [$id,$amount,$tax]) {
			$row=new Contracts(['currency_id'=>$id,'total'=>$amount,'charge'=>$tax]);
			$row->populateRelation('currency',new Currency(['id'=>$id,'symbol'=>'<C>']));
			$rows[]=$row;
		}
		$total=$columns['total']['footer'];
		$this->assertSame('',$total([]));
		$this->assertSame('',$total([$rows[0],$rows[2]]));
		$this->assertSame('На странице<br>1&nbsp;030.00&lt;C&gt;',$total($rows));
		$this->assertSame('На странице<br>103.00&lt;C&gt;<br>5.00&lt;C&gt;',$columns['charge']['footer']($rows));
	}

	/** Стоимость и НДС считаются по строкам выбранной страницы отдельно для каждой валюты. */
	public function testMaterialUsagePageTotals(): void
	{
		$rows=[];
		// Вторая страница содержит две строки одной валюты и одну другой.
		foreach ([[1,900],[1,900],[1,900],[1,30],[2,50],[1,10]] as $i=>[$currencyId,$cost]) {
			$material=new Materials(['count'=>2,'cost'=>$cost,'charge'=>$cost/5,'currency_id'=>$currencyId]);
			$material->populateRelation('currency',new Currency(['id'=>$currencyId,'symbol'=>'C'.$currencyId]));
			$row=new MaterialsUsages(['id'=>$i+1,'count'=>1]);
			$row->populateRelation('material',$material);
			$rows[]=$row;
		}
		$dataProvider=new ArrayDataProvider([
			'allModels'=>$rows,'key'=>'id',
			'pagination'=>['pageSize'=>3,'page'=>0,'route'=>'materials-usages/index'],
		]);
		$columns=require Yii::getAlias('@app/views/materials-usages/columns.php');
		// DynaGrid применяет настройки страницы уже после подключения каталога колонок.
		$dataProvider->pagination->setPage(1);
		$this->assertSame([4,5,6],$dataProvider->getKeys(),'Подключение колонок не должно фиксировать страницу.');
		$html=DynaGridWidget::widget([
			'id'=>'test-usage-totals','model'=>new MaterialsUsages(),'dataProvider'=>$dataProvider,
			'allowPageSetting'=>false,'docsPanel'=>false,
			'columns'=>array_intersect_key($columns,['cost'=>true,'charge'=>true]),
		]);
		$this->assertSame(1,preg_match('~<tfoot\b[^>]*>(.*?)</tfoot>~s',$html,$matches));
		$this->assertStringContainsString('На странице',$matches[1]);
		preg_match_all('~\d+\.\d{2}C\d+~',$matches[1],$amounts);
		$this->assertSame(['20.00C1','25.00C2','4.00C1','5.00C2'],$amounts[0]);
	}

	/** Явное отключение итогов исключает вызов обработчика даже при наличии строк. */
	public function testDisabledPageFooter(): void
	{
		$html=DynaGridWidget::widget([
			'id'=>'test-no-totals','model'=>new MaterialsUsages(),'docsPanel'=>false,
			'gridOptions'=>['showFooter'=>false],
			'dataProvider'=>new ArrayDataProvider([
				'allModels'=>[new MaterialsUsages(['id'=>1,'count'=>2])],'pagination'=>false,
			]),
			'columns'=>['count'=>[
				'value'=>'count',
				'footer'=>static fn()=>throw new \LogicException('Итоги отключены'),
			]],
		]);
		$this->assertStringNotContainsString('<tfoot',$html);
	}

	/** Поиск и шаблон должны использовать один ID, а вкладки — свои настройки. */
	public function testVisibleAttributesUseIndexLayout(): void
	{
		$cache=DynaGridWidget::$visibleColumnsCache;
		$instance=DynaGridWidget::$instance;
		try {
			foreach (ModelHelper::getModelClasses() as $class) {
				$index=StringHelper::class2Id($class).'-index';
				$id=$class::$indexGridId??$index;
				$this->assertSame($id,DynaGridWidget::resolveGridId($class),$class);

				$model=new $class();
				$field=array_key_first($model->attributeData());
				if ($field===null) continue;
				// Разбор раскладки обходит все имена модели, в том числе псевдонимы API с дефисом.
				$tab=$index.'-tab';
				if (!empty($class::$defaultColumns)) {
					// Первое открытие списка и вкладка той же модели могут иметь разный набор полей.
					DynaGridWidget::$visibleColumnsCache=[$id=>null,$tab=>null];
					$initial=array_values(array_intersect(array_keys($model->attributeData()),$class::$defaultColumns));
					$this->assertSame($initial,DynaGridWidget::fetchVisibleAttributes($model,$index),$class);
					$this->assertSame([$field],DynaGridWidget::fetchVisibleAttributes($model,$tab,[$field]),$class);
				}
				DynaGridWidget::$visibleColumnsCache=[$index=>[],$tab=>[]];
				DynaGridWidget::$visibleColumnsCache[$id]=[hash('crc32',$field)];
				$this->assertSame([$field],DynaGridWidget::fetchVisibleAttributes($model,$index),$class);
				$this->assertSame([],DynaGridWidget::fetchVisibleAttributes($model,$tab),$class);
			}
		} finally {
			DynaGridWidget::$visibleColumnsCache=$cache;
			DynaGridWidget::$instance=$instance;
		}
	}
}
