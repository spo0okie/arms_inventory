<?php

use app\components\gridColumns\ItemColumn;
use app\components\widgets\page\ModelWidget;
use app\models\OrgStruct;

return [
	'name'=>[
		'class'=>ItemColumn::class,
		'options'=>['static_view'=>true],
	],
	'org_id'=>[
		'value'=>static fn (OrgStruct $item)=>ModelWidget::widget([
			'model'=>$item->partner,
			'options'=>['static_view'=>true],
			'empty'=>'',
		]),
	],
	'parent_id'=>[
		'value'=>static fn (OrgStruct $item)=>ModelWidget::widget([
			'model'=>$item->parent,
			'options'=>['static_view'=>true],
			'empty'=>'',
		]),
	],
	'hr_id',
];
