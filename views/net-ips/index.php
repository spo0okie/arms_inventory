<?php

use app\models\NetIps;
use yii\widgets\Pjax;

/** @var yii\web\View $this */
/** @var app\models\NetIpsSearch $searchModel */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var yii\data\ArrayDataProvider|null $networkProvider */
/** @var int $switchArchivedCount */

// Один запрос заменяет адреса и добавляет или убирает подсказку подходящей сети.
Pjax::begin(['id'=>'net-ips-outer-div','timeout'=>30000]);
echo $this->render('/layouts/index',[
	'model'=>new NetIps(),
	'searchModel'=>$searchModel,
	'dataProvider'=>$dataProvider,
	'switchArchivedCount'=>$switchArchivedCount??null,
]);
if ($networkProvider) {
	// Цель подсветки из документации (docs/help/models/net-ips.md).
	echo '<h4 class="mt-4 mb-2" data-doc-anchor="matching-network">Адрес не найден, но есть подходящая сеть</h4>';
	echo $this->render('/networks/table',['dataProvider'=>$networkProvider,'searchModel'=>null]);
}
Pjax::end();
