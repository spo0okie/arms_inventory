<?php

use app\components\widgets\page\ModelWidget;
use app\helpers\FieldsHelper;
use app\models\MaterialsUsages;
use yii\helpers\Html;

/* @var $this yii\web\View */

/** Стоимость и НДС расхода считаем в валюте исходной партии. */
$moneyColumn=static fn(string $field): array=>[
	'contentOptions'=>['class'=>'text-right'],
	'footerOptions'=>['class'=>'text-right'],
	'value'=>static fn(MaterialsUsages $usage)=>$usage->$field
		? number_format($usage->$field,2,'.','&nbsp;').Html::encode($usage->currency->symbol??'') : '',
	'footer'=>FieldsHelper::moneyFooter($field,'material.currency_id'),
];

return [
	'place'=>[
		'value'=>fn(MaterialsUsages $usage)=>$usage->material?->place?->renderItem($this,['full'=>true]),
	],
	'material'=>[
		'value'=>static fn(MaterialsUsages $usage)=>ModelWidget::widget(['model'=>$usage->material,'options'=>['from'=>false]]),
	],
	'count'=>[
		'format'=>'text',
		'value'=>static fn(MaterialsUsages $usage)=>$usage->count.' '.($usage->material->type->units??'type_error'),
	],
	'cost'=>$moneyColumn('cost'),
	'charge'=>$moneyColumn('charge'),
	'to'=>[
		'value'=>fn(MaterialsUsages $usage)=>$usage->renderItem($this,['to'=>true]),
	],
	'date',
];


