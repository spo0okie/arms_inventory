<?php

use app\components\Forms\ArmsForm;
use yii\helpers\Html;

/** @var app\models\SoftVersionTagRule $model */
$creating = $model->isNewRecord;
$rows = $rules ?? [$model];
$form = ArmsForm::begin(['model'=>$model]);
?>
	<?php // Enter сохраняет форму независимо от расположения кнопок черновика. ?>
	<?= Html::submitButton('Сохранить', ['hidden'=>true]) ?>
	<div class="row">
		<div class="col-2">
			<?= $form->field($model, 'tag_id') ?>
		</div>
		<div class="col-10">
			<?= $form->field($model, 'soft_ids') ?>
		</div>
	</div>

	<?php foreach ($rows as $index=>$row): ?>
		<?= $this->render('_version_conditions', [
			'form'=>$form,
			'rule'=>$row,
			'prefix'=>$creating ? "[$index]" : '',
			'deleteable'=>(count($rows)>1),
			'index'=>$index
		]) ?>
	<?php endforeach ?>

	<?php if ($creating): ?>
		<?= Html::hiddenInput('rulesComplete', '1') ?>
		<?= Html::submitButton('Ещё одно правило', ['name'=>'addRule','value'=>'1',	'formnovalidate'=>true,'class'=>'btn btn-outline-primary']) ?>
	<?php endif ?>

	<?= Html::submitButton(count($rows) > 1 ? 'Сохранить правила' : 'Сохранить правило',['class'=>'btn btn-success']) ?>
	<?= Html::a('Отмена', $returnUrl, ['class'=>'btn btn-secondary']) ?>
<?php ArmsForm::end(); ?>
