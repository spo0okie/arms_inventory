<?php

use app\components\gridColumns\ItemColumn;
use app\helpers\ModelHelper;
use app\models\Segments;
use yii\helpers\Html;

/** Имя связи совпадает с ID вкладки в карточке сегмента. */
$countColumn=static fn(string $relation,string $label): array=>[
	'label'=>$label,
	'value'=>static fn(Segments $segment)=>Html::a(
		ModelHelper::relationCount($segment,$relation),
		['/segments/view','id'=>$segment->id,'tab'=>$relation]
	),
];

return [
	// ItemColumn находит item.php сегмента по модели даже из общего index.
	'name'=>['class'=>ItemColumn::class],
	'description'=>['format' =>'text'],
	'services_count'=>$countColumn('services','Сервисы'),
	'networks_count'=>$countColumn('networks','Сети'),
];
