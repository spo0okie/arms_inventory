<?php

use app\components\DynaGridWidget;
use app\components\UrlParamSwitcherWidget;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $searchModel app\models\SoftSearch */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $showComponents bool */
/* @var $componentDelta int */


$this->title = 'Программное обеспечение';
//крошки собираются автоматически в layout (views/layouts/main.php)
$renderer=$this;
$manufacturers=\app\models\Manufacturers::fetchNames();
?>
<div class="soft-index">
    <?= DynaGridWidget::widget([
		'id'=>'soft-index',
        'header'=>$this->title,
        'createButton'=>Html::a('Добавить', ['create'], ['class' => 'btn btn-success']) .
			' // '.UrlParamSwitcherWidget::widget([
				'param'=>'showComponents',
				'hintOff'=>'Скрыть компоненты ПО',
				'hintOn'=>'Показать компоненты ПО',
				'label'=>'Компоненты',
				'labelBadge'=>$componentDelta > 0 ? '+'.$componentDelta : $componentDelta,
				'state'=>$showComponents,
			]),
        'dataProvider' => $dataProvider,
        'filterModel' => $searchModel,
        'columns' => include 'columns.php',
		'defaultOrder' => ['descr','comment','hitsCount','compsCount'],
    ]); ?>
</div>
