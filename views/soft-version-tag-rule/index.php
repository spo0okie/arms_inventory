<?php

use app\components\DynaGridWidget;
use app\controllers\SoftController;
use app\models\SoftVersionTagRule;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = SoftVersionTagRule::$titles;
$columns = [
	'soft_id'=>[
		'value'=>static fn (SoftVersionTagRule $rule)=>$rule->soft
			? Html::a(Html::encode($rule->soft->name), ['/soft/view','id'=>$rule->soft_id,'tab'=>'version-rules'])
			: 'Удалённый продукт',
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
		'value'=>static fn (SoftVersionTagRule $rule)=>$rule->soft
			? Html::a('Изменить', ['/soft/version-rule','id'=>$rule->soft_id,'ruleId'=>$rule->id])
			: '',
	];
}

echo DynaGridWidget::widget([
	'id'=>'soft-version-tag-rule-index',
	'header'=>$this->title,
	'model'=>new SoftVersionTagRule(),
	'columns'=>$columns,
	'dataProvider'=>$dataProvider,
]);
