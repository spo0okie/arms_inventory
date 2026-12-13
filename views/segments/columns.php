<?php

use app\components\gridColumns\ItemColumn;
use yii\helpers\Html;

return [
	// ItemColumn находит item.php сегмента по модели даже из общего index.
	'name'=>['class'=>ItemColumn::class],
	'description'=>['format' =>'text'],
	'services_count'=>[
		'label'=>'Сервисы',
		'value'=>function($data) {
			return Html::a(count($data->services),['segments/view','id'=>$data->id,'tab'=>'services']);
		}
	],
	'networks_count'=>[
		'label'=>'Сети',
		'value'=>function($data) {
			return Html::a(count($data->networks),['segments/view','id'=>$data->id,'tab'=>'networks']);
		}
	],
];
