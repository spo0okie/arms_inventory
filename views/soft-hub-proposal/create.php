<?php

use app\components\softHub\Catalog;
use app\controllers\SoftHubProposalController;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var int $id */
/** @var int|null $target */
/** @var array $values */
/** @var array $preview */

$merge = $target !== null;
$this->title = $merge ? 'Предложить слияние хабу' : 'Предложить изменения хабу';
$this->params['breadcrumbs'][] = ['label'=>'Предложения хабу','url'=>['index']];
$this->params['breadcrumbs'][] = $this->title;
?>
<h1><?= Html::encode($this->title) ?></h1>
<p>Черновик хранится локально. Он не меняет эталон и правила распознавания.
	Для передачи хабу нажмите «Отправить» в журнале предложений.</p>
<?= Html::beginForm(['create','id'=>$id,'target'=>$target], 'post') ?>
<?php if (!$merge): ?>
	<div class="row g-3">
		<div class="col-md-6">
			<?= Html::label('Источник изменения', 'proposal-kind') ?>
			<?= Html::dropDownList('kind', $preview['kind'], ['manual'=>'Ручная правка','ai'=>'С помощью ИИ'], [
				'id'=>'proposal-kind','class'=>'form-select',
			]) ?>
		</div>
		<?php foreach (SoftHubProposalController::FIELD_LABELS as $field=>$label):
			$name = 'Soft['.$field.']';
			$options = ['class'=>'form-control','id'=>'proposal-'.$field];
		?>
			<div class="col-md-6">
				<?= Html::label($label, 'proposal-'.$field) ?>
				<?= $field === 'descr'
					? Html::textInput($name, $values[$field], $options + ['required'=>true,'maxlength'=>255])
					: Html::textarea($name, $values[$field], $options + ['rows'=>3]) ?>
			</div>
		<?php endforeach ?>
	</div>
	<?= Html::submitButton('Показать изменения', ['name'=>'stage','value'=>'preview','class'=>'btn btn-outline-primary my-3']) ?>
	<p>После редактирования обновите предпросмотр. Проверьте, что свободный текст и ссылки не содержат внутренних сведений.</p>
<?php endif ?>
<h2 class="h5">Предпросмотр</h2>
<?= $this->render('_changes', [
	'payload'=>$preview,'before'=>$preview['before'],'selectable'=>false,'accepted'=>[],
	'localId'=>$id,'targetId'=>$target,
]) ?>
<?php if ($merge || $preview['fields']): ?>
	<?php if ($merge): ?><p>Первая карточка предлагается к объединению со второй. Решение принимает администратор хаба.</p><?php endif ?>
	<?= Html::hiddenInput('hash', Catalog::hash($preview)) ?>
	<div class="mt-3">
		<?= Html::submitButton('Сохранить локальный черновик', ['name'=>'stage','value'=>'draft','class'=>'btn btn-primary']) ?>
	</div>
<?php else: ?>
	<p>Изменённых полей нет.</p>
<?php endif ?>
<?= Html::endForm() ?>
