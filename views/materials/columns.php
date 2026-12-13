<?php

use app\components\widgets\page\ModelWidget;
use app\models\Materials;

/* @var $this yii\web\View */
// В карточке категории тип уже указан в заголовке.
$showTypes??=true;

return [
	'place'=>[
		'value'=>static fn(Materials $data)=>ModelWidget::widget(['model'=>$data->place,'options'=>['full'=>true]]),
	],
	'model'=>[
		'value'=>fn(Materials $data)=>$data->renderItem($this,['from'=>false,'name'=>$showTypes?null:$data->model]),
	],
	'comment',
	'date',
	'rest',
	'count'=>[
		'label'=>'Поступило',
	]
];
