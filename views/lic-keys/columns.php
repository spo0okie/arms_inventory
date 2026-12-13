<?php

use app\components\gridColumns\ItemColumn;
use app\components\ListObjectsWidget;
use app\components\widgets\page\ModelWidget;
use app\models\LicKeys;

return [
	'lic_item'=>[
		'value'=>static fn(LicKeys $key)=>ModelWidget::widget(['model'=>$key->licItem]),
	],
	// item.php показывает только сокращённое значение ключа.
	'key_text'=>['class'=>ItemColumn::class],
	'links'=>[
		'wrapMode'=>'wrap',
		'value'=>static fn(LicKeys $key)=>ListObjectsWidget::grid(
			array_merge($key->arms,$key->comps,$key->users),
			['icon'=>true,'static_view'=>true]
		),
	],
	'comment',
];
