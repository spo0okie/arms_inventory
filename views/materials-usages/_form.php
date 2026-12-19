<?php

use app\components\Forms\ArmsForm;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $model app\models\MaterialsUsages */
/* @var $form yii\widgets\ActiveForm */
// При повторном показе формы сохраняем введённое значение, включая ошибочное.
if ($model->returnCount === null && $model->count < 0 && $model->techs_id) {
	$model->returnCount = abs($model->count);
}
$return = $model->returnCount !== null;
?>

<div class="materials-usages-form">

    <?php $form = ArmsForm::begin([
	    'action' => $model->isNewRecord? Url::to(['materials-usages/create']): Url::to(['materials-usages/update','id'=>$model->id]),
		'model' => $model
    ]); ?>

    <div class="row">
        <div class="col-md-7">
	        <?= $return
				? $form->field($model, 'materials_id')->label('Партия для возврата')->hint(false)->select2()
				: $form->field($model, 'materials_id')->select2() ?>
        </div>
        <div class="col-md-2">
	        <?= $return
				? $form->field($model, 'returnCount')->input('number',['min'=>1])
				: $form->field($model, 'count') ?>
        </div>
        <div class="col-md-3">
	        <?= $form->field($model, 'date')->label($return?'Дата изъятия':'Дата расхода')->date() ?>
        </div>
    </div>
    <div class="row">
        <div class="col-md-6">
	        <?= $form->field($model, 'comment') ?>
        </div>
        <div class="col-md-6">
	        <?= $form->field($model, 'techs_id')->label($return?'Из оборудования':'Оборудование')->hint($return?false:null)->select2() ?>
        </div>
    </div>

	<?= $form->field($model, 'history')->text(['rows' => 6]) ?>

    <div class="form-group">
        <?= Html::submitButton($return?'Сохранить изъятие':'Сохранить', ['class' => 'btn btn-success']) ?>
    </div>

    <?php ArmsForm::end(); ?>

</div>
