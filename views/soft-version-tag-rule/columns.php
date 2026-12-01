<?php

use app\components\DeleteObjectWidget;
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
	'actions'=>[
		'label'=>'Действия',
		'enableSorting'=>false,
		'value'=>static fn (SoftVersionTagRule $rule)=>UpdateObjectWidget::widget([
			'model'=>$rule,
			'url'=>['/soft-version-tag-rule/update','id'=>$rule->id] + $context,
			'options'=>['aria-label'=>'Редактировать правило'],
		]).' '.DeleteObjectWidget::widget([
			'model'=>$rule,
			'url'=>['/soft-version-tag-rule/delete','id'=>$rule->id] + $context,
			'options'=>['aria-label'=>'Удалить правило'],
			'confirmMessage'=>'Удалить правило тегирования для всех связанных продуктов?',
		]),
	],
];
