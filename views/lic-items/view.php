<?php

use app\components\DynaGridWidget;
use app\components\HistoryWidget;
use app\components\LinkObjectWidget;
use app\components\ModelFieldWidget;
use app\models\LicGroups;
use app\models\LicKeys;
use yii\data\ArrayDataProvider;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $model app\models\LicItems */

Url::remember();
$static_view=false;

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

$badge='<span class="badge rounded-pill p-1 m-1 bg-secondary opacity-25">';

$tabs=[];

// В карточке закупки её собственная колонка в таблице ключей избыточна.
$keyColumns=require Yii::getAlias('@app').'/views/lic-keys/columns.php';
unset($keyColumns['lic_item']);
$tabs[]=[
	'id'=>'lic-items',
	//relationForGrid: жадная загрузка привязок ключей под видимые колонки грида
	//(join-аннотации attributeData) - иначе каждый ключ грузит arms/comps/users отдельно
	'label'=>'Ключи '.$badge.count($model->relationForGrid('keys','lic-items-keys')).'</span>',
	'content'=>DynaGridWidget::widget([
		'id' => 'lic-items-keys',
		'header' => 'Лицензионные ключи, полученные в этой закупке',
		'columns' => $keyColumns,
		'dataProvider' => new ArrayDataProvider(['allModels'=>$model->keys]),
		'model' => new LicKeys(),
		'createButton' => Html::a('Добавить ключ',
			['/lic-keys/create','LicKeys[lic_items_id]'=>$model->id],
			['class'=>'open-in-modal-form btn btn-success','data-reload-page-on-submit'=>1]
		),
	]),
];

$licType='items';
$this->params['navTabs']=array_merge($tabs, require __DIR__.'/../lic-links/tabs.php');
$this->params['tabsParams']=[
	'cookieName'=>'lic-items-view-tab-'.$model->id,
];
