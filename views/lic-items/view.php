<?php

use app\components\HistoryWidget;
use app\components\LinkObjectWidget;
use app\components\ModelFieldWidget;
use app\components\TabsWidget;
use app\models\LicGroups;
use app\models\LicItems;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $model app\models\LicItems */

Url::remember();
$static_view=false;
// Статус всей закупки не должен загружать коллекцию ключей до выбора страницы.
LicItems::loadKeyUsage([$model]);

$this->title = $model->descr;
$this->params['breadcrumbs']=[];
$breadcrumbs=[];
$breadcrumbs[] = ['label' => LicGroups::$titles, 'url' => ['lic-groups/index']];
$breadcrumbs[] = ['label' => $model->licGroup->descr, 'url' => ['lic-groups/view','id'=>$model->lic_group_id]];
$breadcrumbs[] = $this->title;

$this->params['breadcrumbs']=$breadcrumbs;

$this->params['headerContent']=
	'<div class="flex-row d-flex flex-nowrap align-content-stretch">'
		.'<div class="me-5 flex-lg-shrink-1">'
			.'<h3>'
				/*.LinkObjectWidget::widget([
					'model'=>$model->licGroup,
					'static' => true,
				]).' / '*/
				.LinkObjectWidget::widget([
					'model'=>$model,
					'hideUndeletable' => false,
				])
			.'</h3>'
			.\app\components\ModelFieldWidget::renderFieldValue($model,'comment')
			.'<hr/>'
			.ModelFieldWidget::widget([
				'model'=>$model,
				'field'=>'contracts',
				'show_empty'=>true,
				'item_options'=>['static_view'=>true],
				'glue'=>'<br>',
				'message_on_empty'=>'<div class="alert-striped text-center w-100 p-2">
								<span class="fas fa-exclamation-triangle"></span>
									ОТСУТСТВУЮТ
								<span class="fas fa-exclamation-triangle"></span>
							</div>'
			])
		.'</div>'
	.'<div class="me-5 flex-lg-shrink-1">'
		.ModelFieldWidget::widget(['model'=>$model,'field'=>'responsible', 'item_options'=>['short'=>true]])
		.ModelFieldWidget::widget(['model'=>$model,'field'=>'support', 'item_options'=>['short'=>true]])
	.'</div>'
	.'<div class="me-5 flex-lg-shrink-1">'
		.ModelFieldWidget::widget(['model'=>$model,'field'=>'serviceEffective','item_options'=>['static_view'=>true]])
		.$this->render('/attaches/model-list',compact(['model','static_view']))
	.'</div>'
	.'<div class="flex-fill flex-lg-shrink-0">'
		.'<div class="float-end text-end">'
		.'<small class="opacity-75 ">'.HistoryWidget::widget(['model'=>$model]).'</small>'
		.$this->render('stat',['model'=>$model])
		.'</div>'
	.'</div>'
.'</div>';

$tabs=[];

// В карточке закупки её собственная колонка в таблице ключей избыточна.
$keyColumns=require Yii::getAlias('@app').'/views/lic-keys/columns.php';
unset($keyColumns['lic_item']);
$tabs[]=TabsWidget::dynagridTab('lic-items','Ключи ',$model->getKeys(),[
	'id'=>'lic-items-keys',
	'header'=>'Лицензионные ключи, полученные в этой закупке',
	'columns'=>$keyColumns,
	'defaultOrder'=>array_keys($keyColumns),
	'createButton'=>Html::a('Добавить ключ',
		['/lic-keys/create','LicKeys[lic_items_id]'=>$model->id],
		['class'=>'open-in-modal-form btn btn-success','data-reload-page-on-submit'=>1]
	),
]);

$licType='items';
$this->params['navTabs']=array_merge($tabs, require __DIR__.'/../lic-links/tabs.php');
$this->params['tabsParams']=[
	'cookieName'=>'lic-items-view-tab-'.$model->id,
];
