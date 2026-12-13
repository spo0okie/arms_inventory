<?php

use app\models\Segments;
use kartik\grid\GridView;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

echo GridView::widget([
	'dataProvider' => $dataProvider,
	'columns' => [
		[
			'attribute'=>'name',
			'format'=>'raw',
			// Тот же вывод модели, что в ItemColumn, с собственной ячейкой компактного GridView.
			'value'=>fn(Segments $segment)=>$segment->renderItem($this),
			'contentOptions'=>['class'=>'text-nowrap']
		],
		'description:ntext',
	],
	'layout'=>'{items}'
]);
