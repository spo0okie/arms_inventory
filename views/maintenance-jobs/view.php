<?php

use app\components\ShowArchivedWidget;
use app\components\TabsWidget;
use app\components\widgets\page\ModelWidget;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\web\YiiAsset;

/* @var $this yii\web\View */
/* @var $model app\models\MaintenanceJobs */

Url::remember();

$this->title = $model->name;
//крошки собираются автоматически в layout (views/layouts/main.php)
YiiAsset::register($this);

$this->params['headerContent']=$this->render('header',['model'=>$model]);


$tabs=[];

$tabs[]=TabsWidget::asyncDynagridTab('children','maintenance-jobs-index','Состав',
	['/maintenance-jobs/children-tree','id'=>$model->id,'showArchived'=>ShowArchivedWidget::isOn()],
	Html::a('Добавить дочернюю операцию',[
		'create','MaintenanceJobs'=>['parent_id'=>$model->id]
	],[
		'class'=>'badge text-bg-success m-0'
	])
);

$tabs[]=TabsWidget::dynagridTab('services','Сервисы',$model->getServices(),[
	'id'=>'job-services',
	'columns'=>require __DIR__.'/../services/columns.php',
]);

$tabs[]=TabsWidget::dynagridTab('computers','ОС / ВМ',$model->getComps(),[
	'id'=>'job-comps',
	'columns'=>require __DIR__.'/../comps/columns.php',
]);

$tabs[]=TabsWidget::dynagridTab('techs','Оборудование',$model->getTechs(),[
	'id'=>'job-techs',
	'columns'=>require __DIR__.'/../techs/columns.php',
]);

if (is_object($model->scheduleRecursive)) {
	$tabs[]=[
		'id'=>'schedule',
		'label'=>'Расписание выполнения',
		'content'=>ModelWidget::widget(['model'=>$model->scheduleRecursive,'static_view'=>false,'view'=>'card']),
	];
}


TabsWidget::addWikiLinks($tabs,$model->links);	//добавляем из вики

$this->params['navTabs']=$tabs;
$this->params['tabsParams']=[
	'cookieName'=>'jobs-view-tab-'.$model->id,
];
