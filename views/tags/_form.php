<?php

use app\components\Forms\ArmsForm;
use yii\helpers\Html;

/**
 * @var yii\web\View $this
 * @var app\models\Tags $model
 * @var yii\widgets\ActiveForm $form
 */
?>

<div class="tags-form">

    <?php $form = ArmsForm::begin(); ?>
    <div class="row">
	    <div class="col-4"><?= $form->field($model, 'name')->textInput(['maxlength' => true]) ?></div>
	    <div class="col-4"><?= $form->field($model, 'color') ?></div>
	    <div class="col-4"><?= $form->field($model, 'slug') ?></div>
    </div>


    <div class="row">
    	<div class="col-7"><?= $form->field($model, 'description')->textAutoresize(['rows' => 2]) ?></div>
     	<div class="col-5"><?= $form->field($model, 'links')->textAutoresize(['rows' => 2]) ?></div>
    </div>






    <?= $form->field($model, 'status_set')->dropDownList(\app\models\SoftTagDecision::SETS, ['prompt'=>'Без статусов']) ?>
    <?= $form->field($model, 'inheritable') ?>
    <?= $form->field($model, 'archived')->checkbox() ?>

    <div class="form-group">
        <?= Html::submitButton($model->isNewRecord ? 'Создать' : 'Сохранить', ['class' => 'btn btn-success']) ?>
        <?= Html::a('Отмена', ['index'], ['class' => 'btn btn-default']) ?>
    </div>

    <?php ArmsForm::end(); ?>

</div>
