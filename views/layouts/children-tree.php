<?php

use app\components\DynaGridWidget;
use app\models\base\ArmsModel;
use yii\data\ArrayDataProvider;

/** @var yii\web\View $this */
/** @var ArmsModel $model Корневой объект вкладки. */
/** @var ArrayDataProvider $dataProvider */

// Дерево делит раскладку со списком. Форму настроек принимает карточка корневого объекта.
?>
<div class="children-tree">
	<?= $this->render('async-grid',[
		'model'=>$model,
		'searchModel'=>null,
		'dataProvider'=>$dataProvider,
		'gridId'=>DynaGridWidget::resolveGridId($model::class),
		'source'=>['/'.$model->controllerPath.'/view','id'=>$model->id],
		'gridLayout'=>'{dynagrid}{items}',
	]) ?>
</div>
