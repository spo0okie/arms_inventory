<?php

use app\components\HistoryWidget;
use app\components\LinkObjectWidget;
use app\components\ModelFieldWidget;
use app\models\LicGroups;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $model app\models\LicKeys */

Url::remember();

$this->title = $model->keyShort;
$this->params['breadcrumbs'][] = ['label' => LicGroups::$titles, 'url' => ['lic-groups/index']];
$this->params['breadcrumbs'][] = ['label' => $model->licItem->licGroup->descr, 'url' => ['lic-groups/view','id'=>$model->licItem->lic_group_id]];
$this->params['breadcrumbs'][] = ['label' => $model->licItem->descr, 'url' => ['lic-items/view','id'=>$model->lic_items_id]];
$this->params['breadcrumbs'][] = $this->title;

$this->params['headerContent']=
	'<div class="flex-row d-flex flex-nowrap align-content-stretch">'
		.'<div class="me-5 flex-lg-shrink-1">'
			.'<h3>'
				/*.LinkObjectWidget::widget([
					'model'=>$model->licItem->licGroup,
					'static' => true,
				]).' / '
				.LinkObjectWidget::widget([
					'model'=>$model->licItem,
					'static' => true,
				]).' / '*/
				.LinkObjectWidget::widget([
					'model'=>$model,
					'hideUndeletable' => false,
				])
			.'</h3>'
			.ModelFieldWidget::renderFieldTitle($model,'key_text',null,'h4')
			.'<pre>'.Html::encode($model->key_text).'</pre>'
			.'<hr>'
			.ModelFieldWidget::renderFieldRow($model,'comment')
		.'</div>'
	//.'<div class="me-5 flex-lg-grow-0">'
	//.'</div>'
	//	.'<div class="me-5 flex-lg-shrink-1">'
	//	.'</div>'
		.'<div class="flex-fill flex-lg-shrink-0">'
			.'<div class="float-end text-end">'
				.'<small class="opacity-75 ">'.HistoryWidget::widget(['model'=>$model]).'</small>'
				.$this->render('/attaches/model-list',compact(['model']))
			.'</div>'
		.'</div>'
	.'</div>';

$badge='<span class="badge rounded-pill p-1 m-1 bg-secondary opacity-25">';

$licType='keys';
$this->params['navTabs']=require __DIR__.'/../lic-links/tabs.php';
$this->params['tabsParams']=[
	'cookieName'=>'lic-keys-view-tab-'.$model->id,
];
