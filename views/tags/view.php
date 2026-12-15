<?php

use app\components\DynaGridWidget;
use app\components\ShowArchivedWidget;
use app\components\TabsWidget;
use app\helpers\QueryHelper;
use app\models\Comps;
use app\models\SoftTagDecision;
use yii\data\ActiveDataProvider;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $model app\models\Tags */

$this->params['headerContent'] = $this->render('/layouts/view', ['model'=>$model]);
$this->params['tabsParams'] = ['cookieName'=>'tags-view-tab-'.$model->id];
$showArchived = ShowArchivedWidget::isOn();

$ruleContext = ['tagId'=>$model->id];
$softItemOptions = ['static_view'=>true];
$tabs = [];
$decisions = $model->status_set ? SoftTagDecision::forInstallations(['tag_id'=>$model->id]) : [];
$pending = $model->status_set && Yii::$app->request->get('pending') === '1';
$installations = $model->taggedInstallations(excludeProcessed: $pending ? $decisions : []);
foreach ([
	'services'=>[
		'Сервисы',
		$model->getServices()->orderBy(['name'=>SORT_ASC, 'id'=>SORT_ASC]),
		'services',
		['name','sites','segment','providingSchedule','supportSchedule','responsible','compsAndTechs'],
	],
	'org-structs'=>[
		'Подразделения',
		$model->getOrgStructs()->with('partner', 'parent')->orderBy(['name'=>SORT_ASC, 'id'=>SORT_ASC]),
		'org-struct',
		['name','org_id','parent_id','hr_id'],
	],
	'soft'=>[
		'ПО',
		Comps::find()->where(['comps.id'=>array_keys($installations)])
			->with('domain', 'sandbox', 'arm.place', 'platform', 'netIps')->orderBy(['name'=>SORT_ASC, 'id'=>SORT_ASC]),
		'comps',
		['name','product','ip','mac','os','updated_at','arm_id','places_id','raw_version'],
	],
	'version-rules'=>[
		'Правила тегирования ПО',
		$model->getVersionRules()->with(['soft.manufacturer','tag'])->orderBy('id'),
		'soft-version-tag-rule',
		['soft_ids','format','conditions','actions'],
	],
] as $id=>[$label, $query, $viewDir, $defaultOrder]) {
	$modelClass = $query->modelClass;
	QueryHelper::filterArchived($query, $showArchived);
	$dataProvider = new ActiveDataProvider([
		'query'=>$query,
		'sort'=>false,
		'pagination'=>[
			'pageParam'=>$id.'-page',
			'pageSizeParam'=>$id.'-per-page',
		],
	]);
	$count = $dataProvider->getTotalCount();
	$columns = require __DIR__.'/../'.$viewDir.'/columns.php';
	if ($id === 'soft') {
		// В одной строке ОС перечисляем все продукты, версии которых получили этот тег.
		$columns['product'] = [
			'label'=>'Продукт', 'format'=>'raw', 'filter'=>false,
			// Статусы и ссылки на журнал должны оставаться доступными в узкой колонке.
			'contentOptions'=>['class'=>'text-wrap text-break'],
			'headerOptions'=>['style'=>'width:24%'],
			'value'=>function (Comps $comp) use ($installations, $model, $decisions) {
				$lines = [];
				foreach ($installations[$comp->id] as $productId=>$product) {
					$versions = [];
					foreach ($product['versions'] as $version) {
						$versions[] = Html::encode($version).($model->status_set ? ' '.$this->render('_decision', [
							'tagId'=>$model->id, 'compId'=>$comp->id, 'softId'=>$productId,
							'version'=>$version, 'from'=>'tags',
							'decision'=>$decisions[$model->id][$comp->id][$productId][$version] ?? null,
						]) : '');
					}
					$lines[] = Html::a(Html::encode($product['name']), ['/soft/view', 'id'=>$productId])
						.($model->status_set ? '<br>'.implode('<br>', $versions) : ' '.implode(', ', $versions));
				}
				return implode('<br>', $lines);
			},
		];
	}
	$filter = '';
	if ($id === 'soft' && $model->status_set) {
		// Фильтруем версии до подсчёта ОС и разбиения списка на страницы.
		$filter = Html::a($pending ? 'Все совпадения' : 'Требуют внимания',
			['/tags/view','id'=>$model->id,'pending'=>$pending ? null : 1,'showArchived'=>$showArchived],
			['class'=>'btn btn-outline-primary mb-2']);
	}
	$tabs[] = [
		'id'=>$id,
		'label'=>$label.TabsWidget::badgeStart.$count.TabsWidget::badgeEnd,
		'content'=>$filter.DynaGridWidget::widget([
			'id'=>$id === 'soft' ? 'tags-installations-list' : 'tags-'.$id.'-list',
			'model'=>new $modelClass(),
			'columns'=>$columns,
			'defaultOrder'=>$defaultOrder,
			'dataProvider'=>$dataProvider,
			// Передаём тег карточки в форму создания правила.
			'createButton'=>$id === 'version-rules'
				? Html::a('Добавить правило', ['/soft-version-tag-rule/create'] + $ruleContext, ['class'=>'btn btn-success'])
				: null,
			'gridOptions'=>['emptyText'=>'Связанных записей нет.'],
		]),
		'headerOptions'=>['class'=>$count?'':'muted-tab'],
	];
}

$this->params['navTabs'] = $tabs;

if (Yii::$app->request->isAjax || Yii::$app->request->get('_layout') === 'embed') {
	echo $this->params['headerContent'];
	echo TabsWidget::widget(array_merge(['items'=>$tabs], $this->params['tabsParams']));
}
