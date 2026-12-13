<?php

use app\components\gridColumns\DefaultColumn;
use app\models\MaterialsTypes;
use yii\helpers\Html;

return [
	// В списке нужна ссылка на карточку, а item.php категории выводит статичное имя.
	'name' => [
		'value' => static fn(MaterialsTypes $model) => Html::a(Html::encode($model->name),['materials-types/view','id'=>$model->id]),
	],
	// Именованная колонка остаётся перед счётчиками при нормализации ключей DynaGrid.
	'comment' => ['class'=>DefaultColumn::class],
	'count' => [
		'value' => 'count',
		'contentOptions'=>[
			'class'=>'text-right',
		]
	],
	'rest' => [
		'value' => 'rest',
		'contentOptions'=>[
			'class'=>'text-right',
		]
	],
	'units'
];
