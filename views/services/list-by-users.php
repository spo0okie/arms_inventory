<?php

use app\components\AttributeHintWidget;
use app\components\DynaGridWidget;
use app\helpers\ArrayHelper;
use app\models\Services;
use yii\helpers\Html;
use yii\helpers\Url;

use app\components\widgets\page\ModelWidget;
/* @var $this yii\web\View */
/* @var $searchModel app\models\ServicesSearch */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $disabled_ids array */

Url::remember();

$this->title = 'Распределение по сотрудникам';
//крошки собираются автоматически в layout (views/layouts/main.php)
// Поиск без пагинации. Из тех же строк получаем заголовки, фильтр и число назначений по сотрудникам.
$users=$totals=$supportCount=[];
foreach ($dataProvider->getModels() as $service) {
	/** @var Services $service */
	// Моделирование отсутствий влияет только на число оставшихся сотрудников и цвет ячейки.
	$supportCount[$service->id]=count($service->supportModeling($disabled_ids));
	foreach (array_merge([$service->responsibleRecursive],$service->supportRecursive) as $user) {
		if (!$user) continue;
		$users[$user->id]=$user;
		$totals[$user->id]=($totals[$user->id]??0)+1;
	}
}
$usersFilter=ArrayHelper::getColumn($users,'Ename');
asort($usersFilter,SORT_STRING);
arsort($totals);

$render_columns=[
	[
		'attribute' => 'name',
		'format' => 'raw',
		'value' => static function ($data) {
			return ModelWidget::widget(['model'=>$data,'options'=>['noDelete'=>true]]);
		},
	],
	[
		'attribute' => 'support',
		'header' => AttributeHintWidget::widget([
			'label'=>'#',
			'hint'=>'Количество сотрудников сопровождающих сервис'
		]),
		'format' => 'raw',
		'value'=>static fn(Services $data)=>$supportCount[$data->id],
		'contentOptions'=>static fn(Services $data)=>[
			'class'=>['col_serviceSum',match ($supportCount[$data->id]) {
				0=>'status_Alert',1=>'status_Warning',default=>'status_OK',
			}],
		],
	],
];

// Фильтр сохраняет всех сотрудников, ограничиваем только состав отображаемых колонок.
$selected=is_array($searchModel->responsible_ids) ? $searchModel->responsible_ids : [];
foreach ($totals as $id=>$total) {
	if (!$id || ($selected && !in_array($id,$selected))) continue;
	$disabled=in_array($id,$disabled_ids);
	$render_columns[]=[
		'attribute'=>$id,
		'header'=>$users[$id]->shortName,
		'filter'=>Html::a(
			$disabled?'Восстановить':'Отключить',
			Url::currentNonRecursive(['disabled_ids'=>ArrayHelper::itemToggle($disabled_ids,(string)$id)]),
			[
				'class'=>'btn '.($disabled?'btn-success':'btn-warning'),
				'qtip_ttip'=>'Смоделировать отсутствие сотрудника',
			]
		),
		'format'=>'raw',
		'value'=>static function(Services $data) use ($id) {
			if ($data->responsible_id==$id) return 'Ответственный';
			if (in_array($id,ArrayHelper::getArrayField($data->support,'id'))) return 'Поддержка';
			return '';
		},
		'footer'=>$total,
		'contentOptions'=>static function(Services $data) use ($id,$disabled) {
			if ($data->responsible_id==$id) return ['class'=>['col_serviceUser',$disabled?'col_missing':'col_responsible']];
			if (in_array($id,ArrayHelper::getArrayField($data->support,'id'))) {
				return ['class'=>['col_serviceUser',$disabled?'col_missing':'col_support']];
			}
			return ['col_serviceUser'];
		},
	];
}

echo '<div class="services-index">';

echo DynaGridWidget::widget([
	'id'=>'index-by-users',
	'dataProvider' => $dataProvider,
	'header'=>$this->title,
	'createButton'=> '<div class="d-flex flex-row flex-nowrap">'
		. '<div>'
			. Html::a('Новый сервис', ['create'], ['class' => 'btn btn-success'])
		. '</div>'
		. '<div class="align-self-stretch row flex-nowrap flex-fill">'
			. $this->render('_search', [
				'model' => $searchModel,
				'action'=>'index-by-users',
				'userFilter'=>$usersFilter
			])
		. '</div>'
	. '</div>',
	'filterModel' => $searchModel,
	'columns' => $render_columns,
	'resizableColumns' => false,
	'gridOptions' => [
		'showFooter' => true,
		'floatHeader'=>true,
		'floatHeaderOptions'=>['top'=>'0'],
	],
]);

echo '</div>';


