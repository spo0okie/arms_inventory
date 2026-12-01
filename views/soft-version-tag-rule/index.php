<?php

use app\components\DynaGridWidget;
use app\controllers\SoftController;
use app\models\SoftVersionTagRule;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = SoftVersionTagRule::$titles;
$columns = [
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
if (SoftController::canEditVersionRules()) {
	$columns['actions'] = [
		'label'=>'Действия',
		'enableSorting'=>false,
		'value'=>static fn (SoftVersionTagRule $rule)=>Html::a('Изменить', ['/soft/version-rule','ruleId'=>$rule->id])
			.' '.Html::a('Удалить', ['/soft/delete-version-rule','ruleId'=>$rule->id], [
				'data-method'=>'post','data-confirm'=>'Удалить правило тегирования для всех связанных продуктов?',
			]),
	];
}

echo DynaGridWidget::widget([
	'id'=>'soft-version-tag-rule-index',
	'header'=>$this->title,
	'createButton'=>SoftController::canEditVersionRules()
		? Html::a('Добавить правило', ['/soft/version-rule'], ['class'=>'btn btn-success'])
		: null,
	'model'=>new SoftVersionTagRule(),
	'columns'=>$columns,
	'dataProvider'=>$dataProvider,
]);
