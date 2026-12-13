<?php

use app\components\gridColumns\ItemColumn;
use app\components\widgets\page\ModelWidget;
use app\models\Networks;

/** @var yii\web\View $this */
return [
	'name'=>['class'=>ItemColumn::class],
	'segment'=>[
		'value'=>static fn(Networks $network)=>ModelWidget::widget(['model'=>$network->segment]),
	],
	'vlan'=>[
		'value'=>static fn(Networks $network)=>ModelWidget::widget(['model'=>$network->netVlan]),
		'contentOptions'=>['class'=>'text-right'],
	],
	'domain'=>[
		// У сети без VLAN оставляем ячейку домена пустой.
		'value'=>fn(Networks $network)=>$network->netDomain?->renderItem($this),
	],
	'usage'=>[
		'value'=>fn(Networks $network)=>$this->render('/networks/used',['model'=>$network]),
	],
	'comment',
];
