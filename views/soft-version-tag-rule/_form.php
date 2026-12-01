<?php

use app\components\Forms\ArmsForm;
use app\models\Tags;
use yii\helpers\Html;

/** @var app\models\SoftVersionTagRule $model */
$creating = $model->isNewRecord;
$rows = $rules ?? [$model];
$selectOptions = ['pluginOptions'=>['dropdownParent'=>$modalParent ?? null]];
$form = ArmsForm::begin(['model'=>$model]);
?>
	<?php // Enter сохраняет форму независимо от расположения кнопок черновика. ?>
	<?= Html::submitButton('Сохранить', ['hidden'=>true]) ?>
	<?= $form->field($model, 'soft_ids')->select2($selectOptions + [
		'options'=>['data-rule-products'=>true],
	]) ?>
	<?= $form->field($model, 'tag_id')->select2($selectOptions + [
		'linkModel'=>Tags::class,
		'data'=>Tags::find()->select('name')->where(['archived'=>0])->orderBy('name')->indexBy('id')->column(),
		'options'=>['data-rule-tag'=>true],
	]) ?>
	<?php foreach ($rows as $index=>$row): ?>
		<?php if (count($rows) > 1): ?>
			<h2 class="h5">Правило <?= $index + 1 ?></h2>
		<?php endif ?>
		<?php $prefix = $creating ? "[$index]" : ''; ?>
		<?= $this->render('/soft/_version_conditions', [
			'selected'=>$row->format ?? '', 'conditions'=>$row->getConditionsArray() ?? [],
			'formatName'=>Html::getInputName($row, $prefix.'format'),
			'conditionsName'=>Html::getInputName($row, $prefix.'conditions'),
			'formatField'=>$form->field($row, 'format'),
			'conditionsField'=>$form->field($row, 'conditions'),
			'idPrefix'=>Html::getInputId($row, $prefix.'conditions').'-', 'tagging'=>true,
		]) ?>
		<?php if (count($rows) > 1): ?>
			<?= Html::submitButton('Убрать правило', ['name'=>'removeRule','value'=>(string)$index,
				'formnovalidate'=>true,'class'=>'btn btn-outline-secondary mb-3']) ?>
		<?php endif ?>
	<?php endforeach ?>
	<?php if ($creating): ?>
		<?= Html::hiddenInput('rulesComplete', '1') ?>
		<?= Html::submitButton('Ещё одно правило', ['name'=>'addRule','value'=>'1',
			'formnovalidate'=>true,'class'=>'btn btn-outline-primary']) ?>
	<?php endif ?>
	<?= Html::submitButton(count($rows) > 1 ? 'Сохранить правила' : 'Сохранить правило',['class'=>'btn btn-success']) ?>
	<?= Html::a('Отмена', $returnUrl, ['class'=>'btn btn-secondary']) ?>
<?php ArmsForm::end(); ?>
