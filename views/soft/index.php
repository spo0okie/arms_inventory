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
	<?php if (!Yii::$app->user->isGuest && Yii::$app->db->schema->getTableSchema('soft_hub_installations')
		&& ($role = \app\components\softHub\Identity::installation(Yii::$app->db))) {
		$admin = Yii::$app->user->can('admin');
		$client = $role['hub_uuid'] && $role['hub_uuid'] !== $role['uuid'];
		if ($admin) {
			echo Html::a('Дубли ПО', ['/soft-hub/index'], ['class'=>'btn btn-link']);
			if (!$client) echo Html::a('Очередь распознавания', ['/soft-hub-review/index'], ['class'=>'btn btn-link']);
		}
		if ($role['hub_uuid'] && ($admin || ($client && $role['revision'] && (Yii::$app->user->can('edit') || Yii::$app->user->can('edit-soft'))))) {
			echo Html::a('Предложения хабу', ['/soft-hub-proposal/index'], ['class'=>'btn btn-link']);
		}
	} ?>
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
