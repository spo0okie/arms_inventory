<?php

use app\components\DynaGridWidget;
use app\models\ManufacturersDict;
use yii\grid\ActionColumn;
use yii\grid\SerialColumn;

// Нумерация и действия остаются по краям при любой перестановке полей.
return [
	'serial'=>['class'=>SerialColumn::class,'order'=>DynaGridWidget::ORDER_FIX_LEFT],
	'word'=>['attribute'=>'word'],
	'manufacturers_id'=>[
		'filterAttribute'=>'manufacturerName',
		'format'=>'text','wrapMode'=>null,
		'value'=>static fn(ManufacturersDict $entry)=>$entry->manufacturers?->name??'- missing -',
	],
	'actions'=>['class'=>ActionColumn::class,'template'=>'{view} {update}','order'=>DynaGridWidget::ORDER_FIX_RIGHT],
];
