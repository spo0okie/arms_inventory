<?php

use app\helpers\SoftwareVersionFilter;
use yii\helpers\Html;

/** @var app\models\SoftVersionTagRule $rule */
/** @var app\components\Forms\ArmsForm $form */
/** @var string $prefix Индекс строки при создании нескольких правил; пуст при редактировании. */
$selected = $rule->format ?? '';
$conditions = $rule->getConditionsArray() ?? [];
$conditionsName = Html::getInputName($rule, $prefix.'conditions');
$conditionsId = Html::getInputId($rule, $prefix.'conditions');
$formatAttr = $prefix.'format';
$formatId = Html::getInputId($rule, $formatAttr);

// Страницы атрибутов доступны также из общей справки модели.
$helpLink = static function (string $title, string $path, string $anchor = ''): string {
	$route = ['/docs/page', 'path'=>$path];
	if ($anchor !== '') $route['#'] = $anchor;
	return Html::a(Html::encode($title), $route, ['class'=>'open-in-modal-form']);
};

$formats = Yii::$app->params['soft.version_formats'];
if (!isset($deleteable)) $deleteable=false;
if (!isset($index)) $index=0;

?>


<div class="version-editor border p-2 mb-2">
	<div class="d-flex flex-wrap gap-3 align-items-center">
		<div>
			<?= $deleteable?Html::submitButton('×', ['name'=>'removeRule','value'=>(string)$index,	'formnovalidate'=>true,'class'=>'float-end btn']):'' ?>

			<?= $form->field($rule, 'conditions')->hiddenInput(['id'=>$conditionsId, 'name'=>'', 'class'=>'rule-conditions-value'])->error(['class'=>'invalid-feedback d-inline']) ?>

			<?= $form->field($rule, 'format')
				->label('Формат версии', ['for'=>$formatId])
				->dropDownList(array_map(static fn($format)=>$format['label'], $formats), [
					'name'=>Html::getInputName($rule, $formatAttr),
					'id'=>$formatId,
					'class'=>'form-select w-auto version-format mb-0',
					'prompt'=>'Выберите формат',
					'required'=>true,
				]) ?>
		</div>

		<div><?php // Для каждого формата готовим свои поля; в POST входит только активная группа. ?>
			<?php foreach ($formats as $key=>$format): ?>
				<fieldset data-format="<?= Html::encode($key) ?>" <?= $key === $selected ? '' : 'hidden disabled' ?>>
					<?= Html::encode($format['example'] ?? '') ?> <?= $helpLink('Помощь по формату', $format['help'], $format['section'] ?? '') ?>
					<div class="d-flex flex-wrap gap-3 border p-2">

						<?php foreach (SoftwareVersionFilter::HOST_FIELDS + $format['fields'] as $field=>$definition):
							[$label,$type] = $definition;
							// Имена вложенных полей совпадают со структурой conditions при загрузке модели.
							$fieldName = $conditionsName.'['.$key.']['.$field.']';
							$condition = $key === $selected ? ($conditions[$field] ?? []) : [];
							$value = is_string($condition['value'] ?? null) ? $condition['value'] : '';
							$id = $conditionsId.'-'.$key.'-'.$field;
							$operators = $type === 'distribution' ? ['='=>'='] : SoftwareVersionFilter::OPERATORS;
						?>

						<div class="version-condition" data-host="<?= isset(SoftwareVersionFilter::HOST_FIELDS[$field]) ? Html::encode($field) : '' ?>">
							<?= Html::label($label, $id) ?>
							<div class="d-flex flex-wrap align-items-center gap-1">
								<?= Html::dropDownList($fieldName.'[op]', $condition['op'] ?? '=', $operators,
								['class'=>'form-select w-auto condition-op','aria-label'=>'Сравнение: '.$label]) ?>
							<?php // value служит и одиночным порогом, и началом диапазона.
							$options = ['id'=>$id,'class'=>'form-control w-auto condition-value','aria-describedby'=>$id.'-hint']; ?>
							<?php if ($type === 'distribution'):
								$labels = array_keys(Yii::$app->params['soft.os_patterns']);
									echo Html::dropDownList($fieldName.'[value]', $value, array_combine($labels,$labels), $options + ['prompt'=>'Любой']);
							else:
									echo Html::textInput($fieldName.'[value]', $value, $options + [
									'required'=>$field === 'full','data-full'=>$field === 'full' ? '1' : '0','placeholder'=>$field === 'full' ? 'Версия' : 'значение',
								]);
							endif ?>
							<?php if ($type !== 'distribution'): ?>
								<fieldset class="range-options" hidden disabled>
									<div class="d-flex flex-wrap align-items-center gap-1">
										<?= Html::dropDownList($fieldName.'[lowerOp]', $condition['lowerOp'] ?? '>=', ['>='=>'≥','>'=>'>'], ['class'=>'form-select w-auto lower-op','aria-label'=>'Сравнение с нижней границей']) ?>
										<span aria-hidden="true">…</span>
										<?= Html::dropDownList($fieldName.'[upperOp]', $condition['upperOp'] ?? '<', ['<'=>'<','<='=>'≤'], ['class'=>'form-select w-auto upper-op','aria-label'=>'Сравнение с верхней границей']) ?>
										<?= Html::textInput($fieldName.'[end]', is_string($condition['end'] ?? null) ? $condition['end'] : '', ['class'=>'form-control w-auto range-end','placeholder'=>'До','aria-label'=>'Верхняя граница: '.$label,'required'=>true]) ?>
									</div>
								</fieldset>
							<?php endif ?>
							</div>
							<?= Html::tag('small', Html::encode($definition[2] ?? ''), ['id'=>$id.'-hint','class'=>'form-text']) ?>
							<?php if (isset($definition[3])): ?>
								<small><?= $helpLink('?', $format['help'] ?? 'models/soft-version-tag-rule/format.md', $definition[3]) ?></small>
							<?php endif ?>
						</div>
						<?php endforeach ?>
					</div>
				</fieldset>
			<?php endforeach ?>
		</div>
	</div>
	<?= $helpLink('Справка по условиям', 'models/soft-version-tag-rule/conditions.md') ?>
</div>
<?php
$this->registerJs(<<<JS
jQuery('.version-editor').not('[data-editor-ready]').each(function () {
	const editor = this;
	editor.dataset.editorReady = '1';
	const format = editor.querySelector('.version-format');
	const conditionsInput = editor.querySelector('.rule-conditions-value');
	let previousGroup = null;

	// У одиночного порога дополнительные поля отключены, поэтому браузер их не отправляет.
	function refreshCondition(row) {
		const range = row.querySelector('.range-options');
		if (!range) return;
		const isRange = row.querySelector('.condition-op').value === 'range';
		const first = row.querySelector('.condition-value');
		range.hidden = range.disabled = !isRange;
		first.required = isRange || first.dataset.full === '1';
		first.placeholder = isRange ? 'От' : (first.dataset.full === '1' ? 'Версия' : 'Значение');
	}

	function refresh() {
		const groupNow = Array.from(editor.querySelectorAll('fieldset[data-format]')).find(group => group.dataset.format === format.value);
		// Условия ОС общие: переносим их при переключении режима или формата.
		if (previousGroup && groupNow && previousGroup !== groupNow) {
			for (const source of previousGroup.querySelectorAll('[data-host]:not([data-host=""])')) {
				const target = groupNow.querySelector('[data-host="' + source.dataset.host + '"]');
				for (const selector of ['.condition-value','.condition-op','.lower-op','.upper-op','.range-end']) {
					const input = source.querySelector(selector);
					if (input) target.querySelector(selector).value = input.value;
				}
			}
		}
		if (groupNow) previousGroup = groupNow;
		for (const group of editor.querySelectorAll('fieldset[data-format]')) {
			group.hidden = group.disabled = group.dataset.format !== format.value;
		}
		if (groupNow) groupNow.querySelectorAll('.version-condition').forEach(refreshCondition);
		// ActiveForm отслеживает все условия строки через одно скрытое поле и выводит общую ошибку.
		const value = groupNow ? jQuery(groupNow).find(':input').serialize() : '';
		if (conditionsInput.value !== value) jQuery(conditionsInput).val(value).trigger('change');
	}
	editor.addEventListener('input', refresh);
	editor.addEventListener('change', refresh);
	refresh();
});
JS);
