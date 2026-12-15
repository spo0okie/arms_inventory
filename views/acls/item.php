<?php

use app\components\ItemObjectWidget;
use app\components\UpdateObjectWidget;
use app\components\widgets\page\ModelWidget;

/* @var $this yii\web\View */
/* @var $model app\models\Acls */

if (!isset($static_view)) $static_view=false;
if (!isset($modal)) $modal=false;


if (!empty($model)) {
	if (($model->comps_id) and is_object($model->comp))
		echo ModelWidget::widget(['model'=>$model->comp,'options'=>['static_view'=>true]]);
	elseif (($model->techs_id) and is_object($model->tech))
		echo ModelWidget::widget(['model'=>$model->tech,'options'=>['static_view'=>true]]);
	elseif (($model->services_id) and is_object($model->service))
		echo ModelWidget::widget(['model'=>$model->service,'options'=>['static_view'=>true]]);
	elseif (($model->ips_id) and is_object($model->ip))
		echo ModelWidget::widget(['model'=>$model->ip,'options'=>['static_view'=>true]]);
	elseif (($model->networks_id) and is_object($model->network))
		echo ModelWidget::widget(['model'=>$model->network,'options'=>['static_view'=>true]]);
	elseif (($model->segments_id) and is_object($model->segment))
		echo ModelWidget::widget(['model'=>$model->segment,'options'=>['static_view'=>true]]);
	else {
		echo $name??$model->sname;
	}

	echo ItemObjectWidget::widget([
		'show_archived'=>$show_archived??null, // Учитываем явный режим списка.
		'model'=>$model,
		'name'=>empty($noIcon)?'<i class="fas fa-key"></i>':'',
		'noDelete'=>true,
		'static'=>$static_view,
		'modal'=>$modal,
	]);
}
