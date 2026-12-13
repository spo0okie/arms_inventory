<?php

use app\components\DynaGridWidget;
use app\components\ShowArchivedWidget;
use app\components\UrlParamSwitcherWidget;
use app\models\Services;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $searchModel app\models\ServicesSearch */
/* @var $dataProvider yii\data\DataProviderInterface */
/* @var $tree bool */
/* @var $switchParentCount int */
/* @var $switchArchivedCount int */

Url::remember();
$tree??=false;
$this->title=Services::$titles.($tree?' (Дерево)':'');
if ($tree) $this->params['breadcrumbs'][]=$this->title;

$filtered=false;
foreach (Yii::$app->request->get('ServicesSearch',[]) as $field) {
	if ($field) $filtered=true;
}
$badge=$filtered?'bg-danger':'bg-secondary';
/** Положительная разница показывает, сколько строк добавит переключатель. */
$delta=static fn($count)=>$count>0 ? '+'.$count : $count;
$links=[Html::a('Новый сервис',['create'],['class'=>'btn btn-success'])];
// Дочерние узлы уже входят в дерево. В плоском списке их можно включать отдельно.
if (!$tree) {
	$links[]=UrlParamSwitcherWidget::widget([
		'param'=>'showChildren',
		'hintOff'=>'Скрыть дочерние сервисы',
		'hintOn'=>'Показать дочерние сервисы',
		'label'=>'Дочерние',
		'labelBadgeBg'=>$badge,
		'labelBadge'=>$delta($switchParentCount-$dataProvider->totalCount),
		'state'=>(bool)$searchModel->parent_id,
	]);
}
$links[]=ShowArchivedWidget::widget([
	'labelBadgeBg'=>$badge,
	'labelBadge'=>$delta($switchArchivedCount-$dataProvider->totalCount),
]);
$links[]=Html::a('Распределение по сотрудникам','index-by-users');
$links[]=$tree ? Html::a('Список','index') : Html::a('Дерево','index-tree');
?>
<div class="services-index">
	<?= DynaGridWidget::widget([
		'id'=>'services-index',
		'header'=>Html::encode($this->title),
		'columns'=>require 'columns.php',
		'defaultOrder'=>Services::$defaultColumns,
		'createButton'=>implode(' // ',$links),
		'dataProvider'=>$dataProvider,
		'filterModel'=>$searchModel,
	]) ?>
</div>
