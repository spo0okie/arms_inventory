<?php

use app\components\gridColumns\ItemColumn;
use app\components\ListObjectsWidget;
use app\components\widgets\page\ModelWidget;
use app\models\NetIps;
use app\models\Users;

return [
	// Бейджи интеграций уже представлены отдельными колонками реестра.
	'text_addr'=>['class'=>ItemColumn::class,'options'=>['integration_badges'=>false]],
	'network'=>[
		'value'=>static fn(NetIps $ip)=>ModelWidget::widget(['model'=>$ip->network]),
	],
	'vlan'=>[
		'value'=>static fn(NetIps $ip)=>$ip->network ? ModelWidget::widget(['model'=>$ip->network->netVlan]) : null,
	],
	'attached'=>[
		'wrapMode'=>'list',
		'value'=>static fn(NetIps $ip)=>ListObjectsWidget::grid(
			array_merge($ip->comps,$ip->techs,$ip->users),
			static fn($model)=>$model instanceof Users
				? ['static_view'=>false,'short'=>true,'noDelete'=>true]
				: ['static_view'=>false]
		),
	],
	'comment',
];
