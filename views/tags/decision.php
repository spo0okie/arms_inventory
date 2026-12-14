<?php

use app\components\HistoryWidget;
use app\models\SoftTagDecision;
use yii\helpers\Html;
use yii\bootstrap5\ActiveForm;

/** @var SoftTagDecision $model */
/** @var app\models\Tags $tag */
/** @var app\models\Comps $comp */
/** @var string $product */
/** @var array $returnUrl */
$this->title = 'Обработка установки ПО';
?>
<h1><?= Html::encode($this->title) ?></h1>
<p>
	<?= $tag->renderItem($this) ?>
	<?= Html::encode($comp->name.' · '.$product.' · '.$model->version) ?>
</p>
<?php if (!$model->isNewRecord): ?>
	<?= HistoryWidget::widget(['model'=>$model]) ?>
<?php endif ?>
<?php $form = ActiveForm::begin() ?>
<?= $form->errorSummary($model) ?>
<?= $form->field($model, 'status')->dropDownList(array_map(static fn($status)=>$status['label'], SoftTagDecision::STATUSES)) ?>
<?= $form->field($model, 'comment')->textarea(['rows'=>4]) ?>
<?= Html::submitButton('Сохранить', ['class'=>'btn btn-success']) ?>
<?= Html::a('Отмена', $returnUrl, ['class'=>'btn btn-secondary']) ?>
<?php ActiveForm::end() ?>
