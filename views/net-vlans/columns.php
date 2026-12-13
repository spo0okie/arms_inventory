<?php

use app\components\widgets\page\ModelWidget;
use app\models\NetVlans;

return [
	'networks_ids'=>[
		// В списке VLAN ссылки на сети сохраняют действия из карточки.
		'contentOptions'=>['class'=>'text-right','item_options'=>['static_view'=>false]],
	],
	'name'=>[
		// Карточка домена использует этот же обработчик для занятых номеров.
		'value'=>static fn(NetVlans $vlan)=>ModelWidget::widget(['model'=>$vlan]),
		'contentOptions'=>['class'=>'text-right'],
	],
	'vlan'=>['attribute'=>'vlan'],
	'domain_id'=>[
		'value'=>static fn(NetVlans $vlan)=>ModelWidget::widget(['model'=>$vlan->netDomain]),
		'contentOptions'=>['class'=>'text-center'],
	],
	'comment'=>[
		// Сохраняем штатный рендер текста и фильтр по исходному атрибуту.
		'contentOptions'=>['field'=>'commentRecursive'],
	],
];
