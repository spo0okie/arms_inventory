<?php

use app\components\ListObjectsWidget;
use app\components\widgets\page\ModelWidget;
/* @var $this yii\web\View */
$renderer=$this;
return [
	'text_addr'=>[
		'value'=>function($data) use ($renderer){
			return $renderer->render('item',['model'=>$data,'integration_badges'=>false]);
		}
	],
	'network'=>[
		'value'=>function($data) use ($renderer){
			return ModelWidget::widget(['model'=>$data->network]);
		}
	],
	'vlan'=>[
		'value'=>function($data) use ($renderer){
			if (is_object($data->network))
				return ModelWidget::widget(['model'=>$data->network->netVlan]);
			return null;
		}
	],
	'attached'=>[
		'value'=>static function($data) {
			$models=array_merge($data->comps,$data->techs,$data->users);
			return $models ? ListObjectsWidget::inline($models,static fn($model)=>
				$model instanceof \app\models\Users
					? ['static_view'=>false,'short'=>true,'noDelete'=>true]
					: ['static_view'=>false]
			) : null;
		}
	],
	'comment',
];


