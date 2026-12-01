<?php

use app\components\DynaGridWidget;
use app\components\TabsWidget;
use yii\data\ActiveDataProvider;

/* @var $this yii\web\View */
/* @var $model app\models\Tags */

$this->params['headerContent'] = $this->render('/layouts/view', ['model'=>$model]);
$this->params['tabsParams'] = ['cookieName'=>'tags-view-tab-'.$model->id];

$ruleContext = ['tagId'=>$model->id];
$softItemOptions = ['static_view'=>true];
$tabs = [];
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
		$model->getSoft()->with('manufacturer')->orderBy(['descr'=>SORT_ASC, 'id'=>SORT_ASC]),
		'soft',
		['descr','comment','hitsCount','compsCount'],
	],
	'version-rules'=>[
		'Правила тегирования ПО',
		$model->getVersionRules()->with(['soft.manufacturer','tag'])->orderBy('id'),
		'soft-version-tag-rule',
		['soft_ids','format','conditions','actions'],
	],
] as $id=>[$label, $query, $viewDir, $defaultOrder]) {
	$modelClass = $query->modelClass;
	$dataProvider = new ActiveDataProvider([
		'query'=>$query,
		'sort'=>false,
		'pagination'=>[
			'pageParam'=>$id.'-page',
			'pageSizeParam'=>$id.'-per-page',
			'params'=>array_replace(Yii::$app->request->queryParams, ['tab'=>$id]),
		],
	]);
	$count = $dataProvider->getTotalCount();
	$tabs[] = [
		'id'=>$id,
		'label'=>$label.TabsWidget::badgeStart.$count.TabsWidget::badgeEnd,
		'content'=>DynaGridWidget::widget([
			'id'=>'tags-'.$id.'-list',
			'model'=>new $modelClass(),
			'columns'=>require __DIR__.'/../'.$viewDir.'/columns.php',
			'defaultOrder'=>$defaultOrder,
			'dataProvider'=>$dataProvider,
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
