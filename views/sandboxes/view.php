<?php

use app\components\TabsWidget;
use yii\helpers\Html;
use yii\web\YiiAsset;

/* @var $this yii\web\View */
/* @var $model app\models\Sandboxes */

//\yii\helpers\Url::remember();

$this->title = $model->name;
//крошки собираются автоматически в layout (views/layouts/main.php)
YiiAsset::register($this);

$card=$this->render('card',['model'=>$model]);
$tabs=[];
$tabs[]=TabsWidget::dynagridTab('computers','ОС / ВМ',$model->getComps(),[
	'id'=>'reqs-comps',
	'columns'=>require __DIR__.'/../comps/columns.php',
	'createButton'=>Html::a('Добавить',['comps/create','Comps'=>['sandbox_id'=>$model->id]],[
		'class'=>'btn btn-success open-in-modal-form',
		'data-reload-page-on-submit'=>1
	]),
]);
?>
<div class="sandboxes-view">
	<?= $card ?>
</div>


<?php
TabsWidget::addWikiLinks($tabs,$model->links);

echo TabsWidget::widget([
	'items'=>$tabs,
	'cookieName'=>'services-view-tab-'.$model->id,
	'options'=>[
		'itemsOptions'=>['class'=>'mx-5'],
		'class'=>'nav-pills',
	]
]);
