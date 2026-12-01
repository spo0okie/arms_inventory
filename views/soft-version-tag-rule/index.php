<?php

use app\components\DynaGridWidget;
use app\models\SoftVersionTagRule;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = SoftVersionTagRule::$titles;
echo DynaGridWidget::widget([
	'id'=>'soft-version-tag-rule-index',
	'header'=>$this->title,
	'createButton'=>Html::a('Добавить правило', ['create'], ['class'=>'btn btn-success']),
	'model'=>new SoftVersionTagRule(),
	'columns'=>require __DIR__.'/columns.php',
	'dataProvider'=>$dataProvider,
]);
