<?php

use app\components\DynaGridWidget;
use app\components\ShowArchivedWidget;
use app\components\UrlParamSwitcherWidget;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $searchModel app\models\SoftSearch */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $showComponents bool */
/* @var $componentDelta int */
/* @var $switchArchivedCount int */


$this->title = 'Программное обеспечение';
//крошки собираются автоматически в layout (views/layouts/main.php)
$columns = include 'columns.php';
// В каталоге ссылка ведёт с названия продукта, а производитель служит подписью.
$columns['descr']['value'] = function ($model) {
	$vendor = $model->manufacturer->name ?? '';
	$prefix = $vendor === '' ? '' : Html::tag('span', Html::encode($vendor).' ·', ['class'=>'text-muted']).' ';
	return $prefix.$this->render('/soft/item', [
		'model'=>$model,
		'name'=>Html::tag('strong', Html::encode($model->descrWithoutVendorPrefix)),
	]);
};
?>
<div class="soft-index">
    <?= DynaGridWidget::widget([
		'id'=>'soft-index',
		'toolButton'=>ShowArchivedWidget::forGrid($searchModel,$dataProvider,$switchArchivedCount),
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
        'columns' => $columns,
		'defaultOrder' => ['descr','comment','hitsCount','compsCount'],
    ]); ?>
</div>
