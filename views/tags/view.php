<?php

use app\components\DynaGridWidget;
use app\components\TabsWidget;
use app\models\Comps;
use yii\data\ActiveDataProvider;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $model app\models\Tags */

$this->params['headerContent'] = $this->render('/layouts/view', ['model'=>$model]);
$this->params['tabsParams'] = ['cookieName'=>'tags-view-tab-'.$model->id];

$ruleContext = ['tagId'=>$model->id];
$softItemOptions = ['static_view'=>true];
$tabs = [];
$installations = $model->taggedInstallations();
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
			'value'=>static function (Comps $comp) use ($installations) {
				$lines = [];
				foreach ($installations[$comp->id] as $productId=>$product) {
					$lines[] = Html::a(Html::encode($product['name']), ['/soft/view', 'id'=>$productId])
						.' '.Html::encode(implode(', ', $product['versions']));
				}
				return implode('<br>', $lines);
			},
		];
	}
	$tabs[] = [
		'id'=>$id,
		'label'=>$label.TabsWidget::badgeStart.$count.TabsWidget::badgeEnd,
		'content'=>DynaGridWidget::widget([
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
