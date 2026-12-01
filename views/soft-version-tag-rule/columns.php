<?php

use app\models\SoftVersionTagRule;
use yii\helpers\Html;

return [
	'soft_ids'=>[
		'enableSorting'=>false,
		'value'=>static fn (SoftVersionTagRule $rule)=>$rule->soft
			? implode('<br>', array_map(static fn ($soft)=>Html::a(Html::encode($soft->name),
				['/soft/view','id'=>$soft->id,'tab'=>'version-rules']), $rule->soft))
			: 'Нет связанных продуктов',
	],
	'tag_id'=>[
		'value'=>static fn (SoftVersionTagRule $rule)=>$rule->tag
			? Html::a(Html::encode($rule->tag->name), ['/tags/view','id'=>$rule->tag_id])
			: 'Удалённый тег',
	],
	'format'=>[
		'format'=>'text',
		'value'=>static fn (SoftVersionTagRule $rule)=>$rule->formatLabel,
	],
	'conditions'=>[
		'format'=>'text',
		'value'=>static fn (SoftVersionTagRule $rule)=>implode(', ', $rule->conditionLabels()),
	],
];
