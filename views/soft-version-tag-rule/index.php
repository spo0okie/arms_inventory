<?php

use app\components\DynaGridWidget;
use app\controllers\SoftController;
use app\models\SoftVersionTagRule;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = SoftVersionTagRule::$titles;
$columns = require __DIR__.'/columns.php';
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
