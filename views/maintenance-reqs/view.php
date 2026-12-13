<?php

use app\components\LinkObjectWidget;
use app\components\ModelFieldWidget;
use app\components\TabsWidget;
use app\components\widgets\page\CornerWidget;
use yii\helpers\Url;
use yii\web\YiiAsset;

/* @var $this yii\web\View */
/* @var $model app\models\MaintenanceReqs */

Url::remember();

$this->title = $model->name;
//крошки собираются автоматически в layout (views/layouts/main.php)
YiiAsset::register($this);
// Задаём режим архивных элементов до рендера карточек и списков.
$cornerWidget=CornerWidget::widget(['model'=>$model,'archivedOptions'=>['reload'=>true]]);

$this->params['headerContent']=
	
	'<div class="flex-row d-flex flex-nowrap align-content-stretch">'
		.'<div class="me-5 flex-shrink-1">'
			.'<h1>'
				.LinkObjectWidget::widget([
					'model'=>$model,
					'confirmMessage' => 'Действительно удалить эти требования?',
					'undeletableMessage'=>'Нельзя удалить эту требования обслуживания, т.к. есть привязанные к ним объекты',
				])
				.($model->is_backup?
					'<span qtip_ttip="Это требование по резервному копированию"><i class="fas fa-archive text-muted"></i></span> ':'')
				.($model->spread_comps?
					'<span qtip_ttip="Требование обслуживания сервисов автоматически распространяется<br> на ОС/ВМ, на которых эти сервисы работают"><i class="fas fa-laptop-code text-muted"></i></span> ':'')
				.($model->spread_techs?
					'<span qtip_ttip="Требование обслуживания сервисов автоматически распространяется<br> на оборудование, на котором эти сервисы работают"><i class="fas fa-print text-muted" ></i></span>':'')
			.'</h1>'
			.\app\components\ModelFieldWidget::renderFieldValue($model,'description')
		.'</div>'
		.'<div class="me-5 flex-lg-shrink-0">'
			.ModelFieldWidget::widget(['model'=>$model,'field'=>'includes'])
			.ModelFieldWidget::widget(['model'=>$model,'field'=>'includedBy'])
		.'</div>'
		.'<div class="flex-fill flex-lg-shrink-0">'
			.$cornerWidget
			.ModelFieldWidget::widget(['model'=>$model,'field'=>'links'])
			.$this->render('/attaches/model-list',['model'=>$model,'static_view'=>false])
		.'</div>'
	.'</div>'
;


$tabs=[];

$tabs[]=TabsWidget::dynagridTab('services','Сервисы',$model->getServices(),[
	'id'=>'reqs-services',
	'columns'=>require __DIR__.'/../services/columns.php',
]);

$tabs[]=TabsWidget::dynagridTab('computers','ОС / ВМ',$model->getComps(),[
	'id'=>'reqs-comps',
	'columns'=>require __DIR__.'/../comps/columns.php',
]);

$tabs[]=TabsWidget::dynagridTab('techs','Оборудование',$model->getTechs(),[
	'id'=>'reqs-techs',
	'columns'=>require __DIR__.'/../techs/columns.php',
]);

$tabs[]=TabsWidget::dynagridTab('jobs','Обслуживание',$model->getJobs(),[
	'id'=>'reqs-jobs',
	'columns'=>require __DIR__.'/../maintenance-jobs/columns.php',
]);

TabsWidget::addWikiLinks($tabs,$model->links);

$this->params['navTabs']=$tabs;
$this->params['tabsParams']=[
	'cookieName'=>'reqs-view-tab-'.$model->id
];
