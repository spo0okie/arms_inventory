<?php

use app\components\gridColumns\ItemColumn;
use app\models\Partners;

return [
	// В списке показываем короткое название, как в варианте medium у item.php.
	'sname'=>['class'=>ItemColumn::class,'options'=>['name'=>'medium']],
	'inn_kpp' => [
		'format'=>'text',
		'value'=>static fn(Partners $model)=>implode(' / ',array_filter([$model->inn,$model->kpp])),
	],
	'comment',
];
