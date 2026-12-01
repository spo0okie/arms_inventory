<?php

use app\helpers\SoftwareVersionFilter;
use yii\helpers\Html;

/** Общий редактор условий для фильтра обнаружений и формы правила. */
$formats = Yii::$app->params['soft.version_formats'];
$mode = isset($formats[$selected]) ? ($formats[$selected]['mode'] ?? 'parts') : '';
$modes = ['full'=>'Полная версия пакета', 'parts'=>'Версия по частям'];

$formatOptions = [];
foreach ($formats as $key=>$format) {
	$group = $format['mode'] ?? 'parts';
	$formatOptions[$key] = ['data-mode'=>$group, 'hidden'=>$group !== $mode, 'disabled'=>$group !== $mode];
}
?>


<div class="version-editor" data-product="<?= Html::encode($model->descr ?? '') ?>">
	<div id="filter_select_section" class="border p-2 d-flex mb-3">
		<div class="me-2">
			<?= Html::label('Что сравниваем?', $idPrefix.'mode') ?>
			<?= Html::dropDownList('', $mode, $modes, [
				'id'=>$idPrefix.'mode','class'=>'form-select w-auto version-mode',
				'prompt'=>$tagging ? 'Выберите режим' : 'Без фильтра версий',
			]) ?>
		</div>
		<div class="me-2">
			<?= Html::label('Формат версии', $idPrefix.'format') ?>
			<?= Html::dropDownList($formatName, $selected, array_map(static fn($format) => $format['label'], $formats), [
				'id'=>$idPrefix.'format','class'=>'form-select w-auto version-format',
				'prompt'=>'Выберите формат','options'=>$formatOptions,'required'=>$tagging,
			]) ?>
		</div>
	</div>
	<?php foreach ($formats as $key=>$format): ?>
		<fieldset data-format="<?= Html::encode($key) ?>" <?= $key === $selected ? '' : 'hidden disabled' ?>>
			<div class="d-flex border p-2">
				<?php foreach (SoftwareVersionFilter::HOST_FIELDS + $format['fields'] as $field=>$definition):
					[$label,$type] = $definition;
					$prefix = $conditionsName.'['.$key.']['.$field.']';
					$condition = $key === $selected ? ($conditions[$field] ?? []) : [];
					$value = is_string($condition['value'] ?? null) ? $condition['value'] : '';
					$id = $idPrefix.$key.'-'.$field;
					$operators = $type === 'distribution' ? ['='=>'='] : SoftwareVersionFilter::OPERATORS;
				?>
					<div class="me-3 version-condition" data-label="<?= Html::encode($label) ?>" data-host="<?= isset(SoftwareVersionFilter::HOST_FIELDS[$field]) ? Html::encode($field) : '' ?>">
						<?= Html::label($label, $id) ?>
						<div class="d-flex gap-2">
						<?= Html::dropDownList($prefix.'[op]', $condition['op'] ?? '=', $operators,
							['class'=>'form-select w-auto condition-op','aria-label'=>'Сравнение: '.$label]) ?>
						<?php $options = ['id'=>$id,'class'=>'form-control w-auto condition-value','aria-describedby'=>$id.'-hint']; ?>
						<?php if ($type === 'distribution'):
							$labels = array_keys(Yii::$app->params['soft.os_patterns']);
							echo Html::dropDownList($prefix.'[value]', $value, array_combine($labels,$labels), $options + ['prompt'=>'Любой']);
						else:
							echo Html::textInput($prefix.'[value]', $value, $options + [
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
	<p class="mt-3" aria-live="polite"><strong>Описание <?= $tagging ? 'правила' : 'фильтра' ?></strong><br><span class="version-summary"></span></p>
</div>
<?php
$words = \yii\helpers\Json::htmlEncode(SoftwareVersionFilter::WORDS);
$this->registerJs(<<<JS
jQuery('.version-editor').each(function () {
	const editor = this;
	const mode = editor.querySelector('.version-mode');
	const format = editor.querySelector('.version-format');
	const tag = editor.closest('form').querySelector('[name="tag_id"]');
	const products = editor.closest('form').querySelector('#rule-products');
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
		const prefix = tag && tag.value ? 'Присвоить тег «' + tag.selectedOptions[0].text + '» установкам ' : 'Установки ';
		const productNames = products
			? Array.from(products.selectedOptions, option => option.text).join(', ') || 'выбранных продуктов'
			: editor.dataset.product;
		editor.querySelector('.version-summary').textContent = prefix + productNames + (summary ? ' — ' + summary : '');
	}
	mode.addEventListener('change', function () {
		format.value = Array.from(format.options).find(option => option.dataset.mode === mode.value)?.value || '';
		refresh();
	});
	editor.addEventListener('input', function (event) {
		if (event.target !== mode) refresh();
	});
	editor.addEventListener('change', refresh);
	if (tag) tag.addEventListener('change', refresh);
	if (products) jQuery(products).on('change', refresh);
	refresh();
});
JS);
