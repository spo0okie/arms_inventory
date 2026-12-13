<?php

use app\components\DynaGridWidget;
use app\models\Networks;
use app\models\NetworksSearch;

/** @var yii\data\DataProviderInterface $dataProvider */
/** @var NetworksSearch|null $searchModel */

echo DynaGridWidget::widget([
	'id'=>DynaGridWidget::resolveGridId(Networks::class),
	'panel'=>false,
	'model'=>$searchModel??new Networks(),
	'dataProvider'=>$dataProvider,
	'filterModel'=>$searchModel,
	'columns'=>require __DIR__.'/columns.php',
	'defaultOrder'=>$columns??Networks::$defaultColumns,
	// В сегменте есть свои фильтры. Подсказка сети обновляется вместе с поиском IP.
	'gridOptions'=>['pjax'=>isset($searchModel)],
]);
