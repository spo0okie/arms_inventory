<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var array $review */
/** @var string $reason */

$id = $review['id'];
$target = $review['target'];
$cards = $review['cards'];
$mode = $review['mode'];
$editable = $mode === 'edit';
$canMerge = ($editable || $mode === 'attach') && !$review['issues'];
$decided = ($review['decision']['state'] ?? '') === 'different';
$this->title = "Проверка слияния ПО #$id → #$target";
$this->params['breadcrumbs'][] = ['label'=>'Возможные дубли ПО','url'=>['index']];
$this->params['breadcrumbs'][] = $this->title;
$labels = [
	'descr'=>'Название','manufacturers_id'=>'Производитель','comment'=>'Описание',
	'items'=>'Основные маски','additional'=>'Дополнительные маски','links'=>'Ссылки',
	'notepad'=>'Локальная заметка','scans_id'=>'Основное изображение',
];
$linkLabels = [
	'soft_in_comps'=>'Паспорта ОС','soft_in_lics'=>'Группы лицензий','soft_in_lists'=>'Списки ПО',
	'soft_version_tag_rule_products'=>'Правила тегов','soft_hits'=>'Обнаружения',
	'soft_tag_decisions'=>'Решения по тегам','tags_links'=>'Прямые теги',
	'comps_rescan_queue'=>'Очередь пересканирования','parents'=>'Родители',
	'components'=>'Компоненты','scans'=>'Изображения',
];
$vendors = $images = [];
foreach ($cards as $card) {
	$vendors[$card['manufacturers_id']] = $card['manufacturer'];
	if ($card['scans_id']) $images[$card['scans_id']] = '#'.$card['scans_id'];
}
if ($editable) {
	$this->registerJs(<<<'JS'
jQuery('#merge-form').on('click', '[data-copy-from]', function () {
	const value = document.getElementById(this.dataset.copyFrom).textContent;
	document.getElementById(this.dataset.copyTo).value = value;
}).on('input change', '[name^="fields["]', function () {
	jQuery('#merge-confirm').prop('checked', false);
});
JS);
}
?>
<h1><?= Html::encode($this->title) ?></h1>
<p><?= Html::a('Поменять направление', ['review','id'=>$target,'target'=>$id]) ?></p>
<?php if ($review['decision']): ?>
	<div class="alert alert-secondary">
		<?= Html::encode($review['decision']['author'].' · '.$review['decision']['created_at'].' UTC · '.$review['decision']['reason']) ?>
	</div>
<?php endif ?>
<?php if ($decided): ?>
	<p>Для этих определений зафиксировано решение «Разные продукты».</p>
<?php elseif ($mode === 'propose'): ?>
	<p>Обе карточки принадлежат хабу. <?= Html::a('Предложить слияние хабу', ['/soft-hub-proposal/create','id'=>$id,'target'=>$target]) ?></p>
<?php elseif ($mode === 'reverse'): ?>
	<p>Эталонную карточку можно выбрать только приёмником. Поменяйте направление.</p>
<?php elseif ($mode === 'attach'): ?>
	<p>На карточку хаба перейдут локальные связи. Все её поля сохранятся без изменений.</p>
<?php else: ?>
	<p>Выберите значения или исправьте их вручную. После любой правки нажмите «Обновить предпросмотр».</p>
<?php endif ?>
<?php foreach ($review['issues'] as $issue): ?>
	<div class="alert alert-warning">
		<?= Html::encode(implode(' · ', array_filter($issue, 'is_scalar'))) ?>
	</div>
<?php endforeach ?>
<?= Html::beginForm(['review','id'=>$id,'target'=>$target], 'post', ['id'=>'merge-form']) ?>
<?= Html::hiddenInput('hash', $review['hash']) ?>
<div class="row g-3">
	<?php foreach ([$id=>'Источник',$target=>'Приёмник'] as $pk=>$side): ?>
		<section class="<?= $editable ? 'col-lg-4' : 'col-lg-6' ?>">
			<h2 class="h5"><?= $side ?> <?= Html::a('#'.$pk, ['/soft/view','id'=>$pk]) ?></h2>
			<p class="text-break">
				<?= $cards[$pk]['owner_uuid'] === $review['installation']['uuid'] ? 'Собственная' : 'Эталон хаба' ?>
				<?= $cards[$pk]['archived'] ? ' · архивная' : '' ?><br>
				<?= Html::encode($cards[$pk]['uuid']) ?>
			</p>
		</section>
	<?php endforeach ?>
	<?php if ($editable): ?><h2 class="col-lg-4 h5">Итоговые поля</h2><?php endif ?>
</div>
<?php foreach ($labels as $field=>$label):
	$select = in_array($field, ['scans_id','manufacturers_id'], true);
	$inputId = 'result-'.$field;
?>
	<div class="row g-3 border-top py-2">
		<?php foreach ([$id,$target] as $pk):
			$value = $field === 'manufacturers_id' ? $cards[$pk]['manufacturer'] : $cards[$pk][$field];
			$outputId = 'value-'.$pk.'-'.$field;
		?>
			<div class="<?= $editable ? 'col-lg-4' : 'col-lg-6' ?>">
				<strong><?= $label ?> · #<?= $pk ?></strong>
				<?php if ($editable && !$select): ?>
					<?= Html::button('Выбрать', ['class'=>'btn btn-sm btn-link','data-copy-from'=>$outputId,'data-copy-to'=>$inputId]) ?>
				<?php endif ?>
				<div style="white-space:pre-wrap;overflow-wrap:anywhere" id="<?= $outputId ?>"><?= Html::encode((string)$value) ?></div>
			</div>
		<?php endforeach ?>
		<?php if ($editable):
			$options = ['class'=>'form-control','id'=>$inputId];
			$name = 'fields['.$field.']';
			$value = $review['resolved'][$field];
		?>
			<div class="col-lg-4">
				<?= Html::label('Итог · '.$label, $inputId) ?>
				<?= match ($field) {
					'manufacturers_id'=>Html::dropDownList($name, $value, $vendors, $options),
					'scans_id'=>Html::dropDownList($name, $value, [''=>'Без основного изображения'] + $images, $options),
					'descr'=>Html::textInput($name, $value, $options + ['required'=>true,'maxlength'=>255]),
					default=>Html::textarea($name, $value, $options + ['rows'=>3]),
				} ?>
			</div>
		<?php endif ?>
	</div>
<?php endforeach ?>
<h2 class="h4 mt-4">Затронутые связи</h2>
<div class="row g-3">
<?php foreach ([$id,$target] as $pk): ?>
	<section class="col-lg-6">
		<h3 class="h5">ПО #<?= $pk ?></h3>
		<?php foreach ($linkLabels as $table=>$label):
			$rows = $review['links'][$pk][$table] ?? [];
			if (!$rows) continue;
		?>
			<details>
				<summary><?= $label ?> (<?= count($rows) ?>)</summary>
				<ul>
				<?php foreach ($rows as $row):
					$line = '#'.(is_array($row) ? $row['target'] : $row);
					if (is_array($row)) {
						if (!empty($row['archived'])) $line .= ' · архивная ОС';
						if (isset($row['tag_id'])) $line .= ' · тег #'.$row['tag_id'];
						if (isset($row['version'])) $line .= ' · версия '.$row['version'];
						if (isset($row['id'])) $line .= ' · связь #'.$row['id'];
					}
				?>
					<li><?= Html::encode($line) ?></li>
				<?php endforeach ?>
				</ul>
			</details>
		<?php endforeach ?>
		<?php if (!$review['links'][$pk]): ?><p>Связей нет.</p><?php endif ?>
	</section>
<?php endforeach ?>
</div>
<?php if ($canMerge): ?>
	<details class="mt-2">
		<summary>ОС для пересканирования (<?= count($review['compIds']) ?>)</summary>
		<?= Html::encode(implode(', ', $review['compIds'])) ?>
	</details>
<?php endif ?>
<?php if (!$decided): ?>
	<?php if ($editable): ?>
		<?= Html::submitButton('Обновить предпросмотр', ['name'=>'decision','value'=>'preview','class'=>'btn btn-outline-primary my-3','formnovalidate'=>true]) ?>
	<?php endif ?>
	<div class="my-3">
		<?= Html::label('Обоснование решения', 'merge-reason') ?>
		<?= Html::textarea('reason', $reason, ['id'=>'merge-reason','class'=>'form-control','required'=>true]) ?>
	</div>
	<label class="mb-3"><?= Html::checkbox('confirm', false, ['id'=>'merge-confirm','required'=>true]) ?> Я проверил обе карточки, итоговые поля и связи.</label>
	<div class="d-flex flex-wrap gap-2">
		<?= Html::submitButton('Разные продукты', ['name'=>'decision','value'=>'different','class'=>'btn btn-outline-secondary']) ?>
		<?php if ($canMerge): ?>
			<?= Html::submitButton("Объединить и удалить #$id", ['name'=>'decision','value'=>'merge','class'=>'btn btn-danger']) ?>
		<?php endif ?>
	</div>
<?php endif ?>
<?= Html::endForm() ?>
