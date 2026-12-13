<?php

use app\models\Scans;
use yii\helpers\Html;

return [
	// Путь остаётся первой колонкой, по ID открывается карточка скана.
	'file'=>['attribute'=>'file'],
	'id'=>['value'=>static fn(Scans $scan)=>Html::a($scan->id,['view','id'=>$scan->id])],
];
