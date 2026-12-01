<?php

use app\components\DynaGridWidget;
use app\models\SoftVersionTagRule;
use yii\data\ArrayDataProvider;
use yii\helpers\Html;

$ruleContext = ['softId'=>$model->id];
echo DynaGridWidget::widget([
	'id'=>'soft-version-rules-list',
	'header'=>'Правила тегирования',
	'model'=>new SoftVersionTagRule(),
	'columns'=>require __DIR__.'/../soft-version-tag-rule/columns.php',
	'defaultOrder'=>['tag_id','format','conditions','actions'],
	// Вкладка обнаружений использует тот же полный набор правил.
	'dataProvider'=>new ArrayDataProvider(['allModels'=>$versionRules, 'pagination'=>false, 'sort'=>false]),
	'gridOptions'=>['emptyText'=>'Правила тегирования пока не заданы.'],
	'createButton'=>Html::a('Добавить правило', ['/soft-version-tag-rule/create'] + $ruleContext, ['class'=>'btn btn-outline-primary']),
]);
