<?php

use app\components\gridColumns\ItemColumn;
use app\models\Ports;

/** @var yii\web\View $this */
return [
	'techs_id'=>['contentOptions'=>['item_options'=>['static_view'=>false],'message_on_empty'=>'- отсутствует -']],
	'name'=>['class'=>ItemColumn::class],
	'comment'=>['value'=>'comment','format'=>'ntext','wrapMode'=>'wrap'],
	'link_techs_id'=>[
		// Связь с устройством целиком тоже проходит через linkPort, только без имени порта.
		'value'=>fn(Ports $port)=>$port->linkPort?->renderItem($this,['include_tech'=>true,'reverse'=>true]),
		'wrapMode'=>'wrap',
	],
];
