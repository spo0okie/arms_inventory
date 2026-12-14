<?php


/* @var $this yii\web\View */
/* @var $model app\models\LicGroups */

use app\components\DynaGridWidget;
use app\components\HistoryWidget;
use app\components\LinkObjectWidget;
use app\components\ModelFieldWidget;
use app\models\LicItems;
use yii\data\ArrayDataProvider;
use yii\helpers\Html;
use yii\helpers\Url;

Url::remember();

$this->title = $model->descr;
$static_view=false;
// Для общего итога нужны все закупки группы. Их же показывает вкладка ниже.
LicItems::loadKeyUsage($model->licItems);
//крошки собираются автоматически в layout (views/layouts/main.php)

$this->params['headerContent']=
	'<div class="flex-row d-flex flex-nowrap align-content-stretch">'
		.'<div class="me-5 flex-lg-shrink-1">'
			.'<h3>'
				.LinkObjectWidget::widget([
					'model'=>$model,
					'confirmMessage' => 'Действительно удалить этот тип лицензий?',
					'undeletableMessage'=>'Нельзя удалить этот тип лицензий, т.к. есть привязанные к нему объекты',
				])
			.'</h3>'
			.'<div class="mb-3">'.ModelFieldWidget::renderFieldValue($model,'comment').'</div>'
			.ModelFieldWidget::widget(['model'=>$model,'field'=>'service'])
		.'</div>'
		.'<div class="me-5 flex-lg-grow-0">'
			.ModelFieldWidget::widget([
				'model'=>$model,
				'field'=>'soft',
				'show_empty'=>true,
				'glue'=>'<br>',
				'message_on_empty'=>'<div class="alert-striped text-center w-100 p-2">
					<span class="fas fa-exclamation-triangle"></span>
						ОТСУТСТВУЮТ
					<span class="fas fa-exclamation-triangle"></span>
				</div>'
			])
			.$this->render('/attaches/model-list',compact(['model','static_view']))
		.'</div>'
		.'<div class="me-5 flex-lg-shrink-1">'
			.ModelFieldWidget::widget(['model'=>$model,'field'=>'responsible', 'item_options'=>['short'=>true]])
			.ModelFieldWidget::widget(['model'=>$model,'field'=>'support', 'item_options'=>['short'=>true]])
		.'</div>'
		.'<div class="flex-fill flex-lg-shrink-0">'
			.'<div class="float-end text-end">'
				.'<small class="opacity-75 ">'.HistoryWidget::widget(['model'=>$model]).'</small>'
				.$this->render('usage',['model'=>$model])
			.'</div>'
		.'</div>'
	.'</div>';

$badge='<span class="badge rounded-pill p-1 m-1 bg-secondary opacity-25">';

$tabs=[];

// В карточке уже известен тип лицензии. Порядок колонок закупок задаёт их каталог.
$itemColumns=require Yii::getAlias('@app').'/views/lic-items/columns.php';
unset($itemColumns['lic_group_id']);
$tabs[]=[
	'id'=>'lic-items',
	'label'=>'Закупки '.$badge.count($model->licItems).'</span>',
	'content'=>DynaGridWidget::widget([
		'id' => 'lic-groups-items',
		//'header' => false,
		'columns' => $itemColumns,
		'dataProvider' => new ArrayDataProvider(['allModels'=>$model->licItems]),
		'model' => new LicItems(),
		'createButton' => Html::a('Добавить закупку',['/lic-items/create','LicItems'=>['lic_group_id'=>$model->id]],['class' => 'btn btn-success']),
	]),
];

$licType='groups';
$this->params['navTabs']=array_merge($tabs, require __DIR__.'/../lic-links/tabs.php');
$this->params['tabsParams']=[
	'cookieName'=>'lic-groups-view-tab-'.$model->id,
];
