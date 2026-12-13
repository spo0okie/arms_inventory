<?php

use app\components\DynaGridWidget;
use app\components\gridColumns\ItemColumn;
use app\models\Manufacturers;
use yii\grid\ActionColumn;
use yii\helpers\Html;

// Обе ссылки открывают ту же карточку, редактирование остаётся в колонке действий.
$link=static fn(Manufacturers $row,$key,$index,$column)=>Html::a(
	Html::encode($row->{$column->attribute}),['view','id'=>$row->id]
);

return [
	'name'=>['class'=>ItemColumn::class,'options'=>['static_view'=>true]],
	'full_name'=>['value'=>$link,'wrapMode'=>null],
	'comment'=>['value'=>$link,'wrapMode'=>null],
	'actions'=>['class'=>ActionColumn::class,'template'=>'{view} {update}','order'=>DynaGridWidget::ORDER_FIX_RIGHT],
];
