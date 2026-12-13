<?php

use app\components\LinkObjectWidget;
use app\models\TechStates;
use yii\helpers\Html;

/** @var yii\web\View $this */
// Флажки только для чтения, без поля формы и повторяющихся id.
$flag=static fn(TechStates $state,$key,$index,$column)=>Html::checkbox(null,(bool)$state->{$column->attribute},[
	'class'=>'form-check-input','disabled'=>true,
]);

return [
	'code'=>['attribute'=>'code'],
	'name'=>[
		'value'=>fn(TechStates $state)=>$state->renderItem($this).LinkObjectWidget::widget([
			'model'=>$state,'name'=>false,'modal'=>true,'hideUndeletable'=>false,
		]),
	],
	'archived'=>['value'=>$flag],
	'operating'=>['value'=>$flag],
	'descr'=>['value'=>'descr','format'=>'ntext','wrapMode'=>'wrap'],
];
