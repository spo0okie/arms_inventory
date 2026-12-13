<?php

use app\components\UpdateObjectWidget;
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
		'value'=>fn(TechStates $state)=>$state->renderItem($this).' '.UpdateObjectWidget::widget([
			'model'=>$state,'modal'=>true,'options'=>['data'=>['pjax'=>0]],
		]),
	],
	'archived'=>['value'=>$flag],
	'operating'=>['value'=>$flag],
	'descr'=>['value'=>'descr','format'=>'ntext','wrapMode'=>'wrap'],
];
