<?php

use app\components\ModelFieldWidget;
use app\components\ShowArchivedWidget;
use app\components\TabsWidget;
use app\models\Users;
use app\models\UsersSearch;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\web\YiiAsset;

/* @var $this yii\web\View */
/* @var $model app\models\Partners */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $searchModel UsersSearch */

Url::remember();

$this->title = $model->sname;
//крошки собираются автоматически в layout (views/layouts/main.php)
YiiAsset::register($this);

//шапка страницы: карточка контрагента + его файлы и услуги
$this->params['headerContent']=
	'<div class="float-end">'.ShowArchivedWidget::widget().'</div>'.
	'<div class="d-flex flex-row flex-wrap">'
		.'<div class="pe-5 flex-fill">'
			.$this->render('card',['model'=>$model])
		.'</div>'
		.'<div class="flex-fill">'
			.$this->render('/attaches/model-list',compact(['model']))
			.ModelFieldWidget::widget(['model'=>$model,'field'=>'services'])
		.'</div>'
	.'</div>';

$tabs=[];

$tabs[]=[
	'id'=>'orgStruct',
	'label'=>'Орг. структура'
		.TabsWidget::badgeStart.count($model->orgStructs).TabsWidget::badgeEnd,
	'content'=>Html::a('Добавить подразделение',[
			'org-struct/create','OrgStruct[org_id]'=>$model->id
		],[
			'class'=>'badge text-bg-success m-0'
		])
		.$this->render('/org-struct/tree-list',['models'=>$model->orgStructs]),
	'headerOptions'=>['class'=>!count($model->orgStructs)?'muted-tab':''],
];

$tabs[]=TabsWidget::dynagridTab('users','Сотрудники',$dataProvider,[
	'columns'=>require __DIR__.'/../users/columns.php',
	'defaultOrder'=>Users::$defaultColumns,
	'filterModel'=>$searchModel,
	'createButton'=>Html::a('Новый '.Users::$title,[
		'users/create','Users[org_id]'=>$model->id
	],[
		'class'=>'btn btn-success open-in-modal-form',
		'data-reload-page-on-submit'=>1
	]),
]);

$tabs[]=TabsWidget::dynagridTab('techs','Оборудование',$model->getTechs(),[
	'id'=>'partners-techs-list',
	'columns'=>require __DIR__.'/../techs/columns.php',
]);

$tabs[]=[
	'id'=>'docs',
	'label'=>'Документы'
		.TabsWidget::badgeStart.count($model->docs).TabsWidget::badgeEnd,
	'content'=>ModelFieldWidget::widget([
		'model'=>$model,
		'field'=>'docs',
		'title'=>false,
		'item_options'=>['partner'=>false,'show_payment'=>true],
		'glue'=>'<br/>'
	]),
	'headerOptions'=>['class'=>!count($model->docs)?'muted-tab':''],
];

$this->params['navTabs']=$tabs;
$this->params['tabsParams']=[
	'cookieName'=>'partners-view-tab-'.$model->id,
];
