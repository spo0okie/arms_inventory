<?php

use app\helpers\SoftwareVersionFilter;
use yii\helpers\Html;

/** @var app\models\SoftVersionTagRule $rule */
/** @var app\components\Forms\ArmsForm $form */
$selected = $rule->format ?? '';
$conditions = $rule->getConditionsArray() ?? [];
$conditionsName = Html::getInputName($rule, $prefix.'conditions');
$conditionsId = Html::getInputId($rule, $prefix.'conditions');
$formatAttr = $prefix.'format';
$formats = Yii::$app->params['soft.version_formats'];
$mode = isset($formats[$selected]) ? ($formats[$selected]['mode'] ?? 'parts') : '';
$modes = ['full'=>'Полная версия пакета', 'parts'=>'Версия по частям'];

$formatOptions = [];
foreach ($formats as $key=>$format) {
	$group = $format['mode'] ?? 'parts';
	$formatOptions[$key] = ['data-mode'=>$group, 'hidden'=>$group !== $mode, 'disabled'=>$group !== $mode];
}
?>


<div class="version-editor">
	<div class="border p-2 d-flex mb-3">
		<div class="me-2">
			<?= Html::label('Что сравниваем?', $conditionsId.'-mode') ?>
			<?= Html::dropDownList('', $mode, $modes, [
				'id'=>$conditionsId.'-mode','class'=>'form-select w-auto version-mode',
				'prompt'=>'Выберите режим',
			]) ?>
		</div>
		<div class="me-2">
			<?= $form->field($rule, 'format')->dropDownList(array_map(static fn($format) => $format['label'], $formats), [
				'name'=>Html::getInputName($rule, $formatAttr), 'id'=>Html::getInputId($rule, $formatAttr),
				'class'=>'form-select w-auto version-format','prompt'=>'Выберите формат','options'=>$formatOptions,'required'=>true,
			]) ?>
		</div>
	</div>
	<?php // ActiveForm отслеживает отдельную группу сравнений как один атрибут строки. ?>
	<?= $form->field($rule, 'conditions')->hiddenInput(['id'=>$conditionsId, 'name'=>'', 'class'=>'rule-conditions-value'])
		->error(['class'=>'invalid-feedback d-block']) ?>
	<?php foreach ($formats as $key=>$format): ?>
		<fieldset data-format="<?= Html::encode($key) ?>" <?= $key === $selected ? '' : 'hidden disabled' ?>>
			<div class="d-flex border p-2">
				<?php foreach (SoftwareVersionFilter::HOST_FIELDS + $format['fields'] as $field=>$definition):
					[$label,$type] = $definition;
					$fieldName = $conditionsName.'['.$key.']['.$field.']';
					$condition = $key === $selected ? ($conditions[$field] ?? []) : [];
					$value = is_string($condition['value'] ?? null) ? $condition['value'] : '';
					$id = $conditionsId.'-'.$key.'-'.$field;
					$operators = $type === 'distribution' ? ['='=>'='] : SoftwareVersionFilter::OPERATORS;
				?>
					<div class="me-3 version-condition" data-label="<?= Html::encode($label) ?>" data-host="<?= isset(SoftwareVersionFilter::HOST_FIELDS[$field]) ? Html::encode($field) : '' ?>">
						<?= Html::label($label, $id) ?>
						<div class="d-flex gap-2">
							<?= Html::dropDownList($fieldName.'[op]', $condition['op'] ?? '=', $operators,
							['class'=>'form-select w-auto condition-op','aria-label'=>'Сравнение: '.$label]) ?>
						<?php $options = ['id'=>$id,'class'=>'form-control w-auto condition-value','aria-describedby'=>$id.'-hint']; ?>
						<?php if ($type === 'distribution'):
							$labels = array_keys(Yii::$app->params['soft.os_patterns']);
								echo Html::dropDownList($fieldName.'[value]', $value, array_combine($labels,$labels), $options + ['prompt'=>'Любой']);
						else:
								echo Html::textInput($fieldName.'[value]', $value, $options + [
								'required'=>$field === 'full','placeholder'=>$field === 'full' ? 'Например, 1.14.0-1+deb11u1' : 'Любое значение',
							]);
						endif ?>
						</div>
						<?= Html::tag('small', Html::encode($definition[2] ?? ''), ['id'=>$id.'-hint','class'=>'form-text']) ?>
					</div>
				<?php endforeach ?>
			</div>
		</fieldset>
	<?php endforeach ?>
	<p class="mt-3" aria-live="polite"><strong>Описание правила</strong><br><span class="version-summary"></span></p>
</div>
<?php
$words = \yii\helpers\Json::htmlEncode(SoftwareVersionFilter::WORDS);
$this->registerJs(<<<JS
jQuery('.version-editor').not('[data-editor-ready]').each(function () {
	const editor = this;
	editor.dataset.editorReady = '1';
	const mode = editor.querySelector('.version-mode');
	const format = editor.querySelector('.version-format');
	const tag = editor.closest('form').querySelector('[data-rule-tag]');
	const products = editor.closest('form').querySelector('[data-rule-products]');
	const conditionsInput = editor.querySelector('.rule-conditions-value');
	const words = $words;
	let previousGroup = null;

	function refresh() {
		for (const option of format.options) {
			if (option.dataset.mode) option.hidden = option.disabled = option.dataset.mode !== mode.value;
		}
		const groupNow = Array.from(editor.querySelectorAll('fieldset[data-format]')).find(group => group.dataset.format === format.value);
		// Условия ОС общие: переносим их при переключении режима или формата.
		if (previousGroup && groupNow && previousGroup !== groupNow) {
			for (const source of previousGroup.querySelectorAll('[data-host]:not([data-host=""])')) {
				const target = groupNow.querySelector('[data-host="' + source.dataset.host + '"]');
				for (const selector of ['.condition-value','.condition-op']) target.querySelector(selector).value = source.querySelector(selector).value;
			}
		}
		previousGroup = groupNow;
		let summary = '';
		for (const group of editor.querySelectorAll('fieldset[data-format]')) {
			group.hidden = group.disabled = group.dataset.format !== format.value;
			if (group.disabled) continue;
			const terms = [format.selectedOptions[0].text];
			for (const row of group.querySelectorAll('.version-condition')) {
				const value = row.querySelector('.condition-value').value.trim();
				if (value) terms.push(row.dataset.label + ' ' + words[row.querySelector('.condition-op').value] + ' ' + value);
			}
			summary = terms.join(', ');
		}
		const prefix = tag.value ? 'Присвоить тег «' + tag.selectedOptions[0].text + '» установкам ' : 'Установки ';
		const productNames = Array.from(products.selectedOptions, option => option.text).join(', ') || 'выбранных продуктов';
		editor.querySelector('.version-summary').textContent = prefix + productNames + (summary ? ' — ' + summary : '');
		const value = groupNow ? jQuery(groupNow).find(':input').serialize() : '';
		if (conditionsInput.value !== value) jQuery(conditionsInput).val(value).trigger('change');
	}
	mode.addEventListener('change', function () {
		format.value = Array.from(format.options).find(option => option.dataset.mode === mode.value)?.value || '';
		refresh();
	});
	editor.addEventListener('input', function (event) {
		if (event.target !== mode) refresh();
	});
	editor.addEventListener('change', refresh);
	jQuery([tag, products]).on('change', refresh);
	refresh();
});
JS);
