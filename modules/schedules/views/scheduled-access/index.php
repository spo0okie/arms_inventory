<?php

use app\components\DynaGridWidget;
use app\components\ShowArchivedWidget;
use app\models\Acls;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\modules\schedules\models\SchedulesAclSearch $searchModel */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var integer $switchArchivedCount */

$this->title = Acls::$scheduleTitles;
//крошки собираются автоматически в layout (views/layouts/main.php)
$this->params['layout-container'] = 'container-fluid';

$renderer=$this;
?>
<div class="schedules-index">
	<?= DynaGridWidget::widget([
		'id' => 'schedules-acl-index',
		'header' => Html::encode($this->title),
		'columns' => require 'columns.php',
		'defaultOrder' => [
			'acePartners',
			'objects',
			'accessTypes',
			'resources',
			'name',
			'accessPeriods',
		],
		'toolButton'=>Html::tag('span',ShowArchivedWidget::forGrid($searchModel,$dataProvider,$switchArchivedCount),['class'=>'p-2']),
		'createButton' => Html::a('Добавить', ['/acls/create','newSchedule'=>1], ['class' => 'btn btn-success']),
		'dataProvider' => $dataProvider,
		'filterModel' => $searchModel,
	]) ?>


</div>
