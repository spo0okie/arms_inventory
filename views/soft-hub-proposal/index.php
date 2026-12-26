<?php

use app\components\softHub\Catalog;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var array $rows */
/** @var bool $hub */
/** @var string|null $id */
/** @var int $page */
/** @var bool $hasNext */

$this->title = $hub ? 'Проверка предложений клиентов' : 'Предложения хабу';
$this->params['breadcrumbs'][] = ['label'=>'ПО','url'=>['/soft/index']];
$this->params['breadcrumbs'][] = $this->title;
$states = [
	'draft'=>'Локальный черновик', 'pending'=>'Ожидает решения',
	'approved'=>$hub ? 'Утверждено' : 'Ожидает получения ревизии',
	'rejected'=>'Отклонено', 'conflict'=>'Конфликт', 'applied'=>'Получено в составе ревизии',
];
$kinds = ['manual'=>'Ручная правка','ai'=>'С помощью ИИ','merge'=>'Слияние'];
?>
<h1><?= Html::encode($this->title) ?></h1>
<?php if ($id !== null): ?>
	<p><?= Html::a('Все предложения', ['index','page'=>$page]) ?></p>
<?php elseif (!$rows): ?>
	<p><?= $page === 1 ? 'Предложений пока нет.' : 'На этой странице предложений нет.' ?></p>
<?php endif ?>
<?php if (!$hub): ?>
	<p>Пока предложение рассматривается, распознавание использует принятый справочник.
		Повторная отправка с тем же идентификатором запрашивает решение хаба.</p>
<?php endif ?>
<?php foreach ($rows as $row):
	$payload = $row['payload'];
	$merge = $payload['kind'] === 'merge';
	$pending = $hub && $row['state'] === 'pending';
	$proposalId = $row['proposal_id'];
?>
	<section class="border rounded p-3 mb-3">
		<h2 class="h5">
			<?= $kinds[$payload['kind']] ?> ·
			<span class="<?= in_array($row['state'], ['conflict','rejected'], true) ? 'text-danger' : 'text-primary' ?>">
				<?= $states[$row['state']] ?>
			</span>
		</h2>
		<p class="text-break">
			<?= Html::a(Html::encode($proposalId), ['index','id'=>$proposalId,'page'=>$page]) ?>
			· <?= Html::encode($row['created_at']) ?> UTC · <?= Html::encode($row['author']) ?>
			<?php if ($hub): ?> · Инсталляция <?= Html::encode($row['source_uuid']) ?><?php endif ?>
			<?php if (isset($row['published_number'])): ?> · Выпуск №<?= (int)$row['published_number'] ?><?php endif ?>
		</p>
		<?php if ($pending): ?>
			<?= Html::beginForm(['decide','id'=>$proposalId], 'post') ?>
			<?= Html::hiddenInput('hash', Catalog::hash($payload)) ?>
		<?php endif ?>
		<?= $this->render('_changes', [
			'payload'=>$payload,'before'=>$row['before'],'selectable'=>$pending && !$merge,'accepted'=>$row['accepted'],
			'localId'=>$row['local_id'],'targetId'=>$row['target_id'],
		]) ?>
		<?php if ($row['reason'] !== null): ?>
			<p class="text-break mt-2">
				<strong><?= Html::encode($row['reviewer'] ?? 'Хаб') ?></strong> · <?= Html::encode($row['reason']) ?>
			</p>
		<?php endif ?>
		<?php if ($pending): ?>
			<?php if ($merge && $row['local_id'] && $row['target_id']): ?>
				<p class="mt-3"><?= Html::a('Перейти к проверке слияния', [
					'/soft-hub/review','id'=>$row['local_id'],'target'=>$row['target_id'],
				], ['class'=>'btn btn-primary']) ?></p>
			<?php elseif ($merge): ?>
				<p class="mt-3">Одна из карточек уже отсутствует. Проверьте журнал слияний.</p>
			<?php endif ?>
			<label class="d-block mt-3">Обоснование решения
				<?= Html::textarea('reason', '', ['required'=>true,'maxlength'=>1024,'rows'=>2,'class'=>'form-control']) ?>
			</label>
			<div class="d-flex gap-2 flex-wrap mt-2">
				<?php if (!$merge): ?>
					<?= Html::submitButton('Утвердить отмеченные поля', ['name'=>'decision','value'=>'approve','class'=>'btn btn-success']) ?>
				<?php endif ?>
				<?= Html::submitButton('Отклонить предложение', ['name'=>'decision','value'=>'reject','class'=>'btn btn-outline-danger']) ?>
			</div>
			<?= Html::endForm() ?>
		<?php elseif (!$hub && in_array($row['state'], ['draft','pending','approved'], true)): ?>
			<?= Html::beginForm(['send','id'=>$proposalId], 'post', ['class'=>'mt-3']) ?>
			<?= Html::submitButton($row['state'] === 'draft' ? 'Отправить' : 'Запросить решение', ['class'=>'btn btn-primary']) ?>
			<?= Html::endForm() ?>
		<?php endif ?>
	</section>
<?php endforeach ?>
<?php if ($id === null && ($page > 1 || $hasNext)): ?>
	<nav aria-label="Страницы предложений" class="d-flex align-items-center gap-3 mb-3">
		<?php if ($page > 1): ?>
			<?= Html::a('Предыдущая', ['index','page'=>$page-1], ['class'=>'btn btn-outline-primary','rel'=>'prev']) ?>
		<?php endif ?>
		<span>Страница <?= $page ?></span>
		<?php if ($hasNext): ?>
			<?= Html::a('Следующая', ['index','page'=>$page+1], ['class'=>'btn btn-outline-primary','rel'=>'next']) ?>
		<?php endif ?>
	</nav>
<?php endif ?>
