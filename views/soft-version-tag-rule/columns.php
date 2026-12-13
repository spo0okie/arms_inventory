<?php

use app\components\UpdateObjectWidget;
use app\models\SoftVersionTagRule;
use yii\helpers\Html;

// Ссылки из карточки сохраняют контекст возврата после изменения правила.
$context = $ruleContext ?? [];
return [
	'soft_ids'=>[
		'enableSorting'=>false,
		'value'=>static fn (SoftVersionTagRule $rule)=>$rule->soft
			? implode('<br>', array_map(static fn ($soft)=>Html::a(Html::encode($soft->name),
				['/soft/view','id'=>$soft->id]), $rule->soft))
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
	'actions'=>[
		'label'=>'Действия',
		'enableSorting'=>false,
		'value'=>static fn (SoftVersionTagRule $rule)=>UpdateObjectWidget::widget([
			'model'=>$rule,
			'url'=>['/soft-version-tag-rule/update','id'=>$rule->id] + $context,
			'options'=>['aria-label'=>'Редактировать правило'],
		]).' '.\app\components\HistoryWidget::widget([
			'model'=>$rule, 'prefix'=>'', 'showUser'=>false, 'showDate'=>false,
			'iconOptions'=>['title'=>'История правила'],
		]),
	],
];
