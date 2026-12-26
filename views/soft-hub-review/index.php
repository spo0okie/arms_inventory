<?php

use app\components\softHub\RecognitionWorker;
use yii\bootstrap5\LinkPager;
use yii\helpers\Html;

/** @var string $state */
/** @var yii\data\Pagination $pages */
/** @var array $jobs */
$this->title = 'Проверка распознавания ПО';
$encode = static fn($value)=>Html::encode((string)$value);
$decode = static fn($value)=>json_decode($value ?? '[]', true, 32, JSON_THROW_ON_ERROR);
?>
<h1><?= $encode($this->title) ?></h1>
<nav class="nav nav-pills mb-3">
	<?php foreach ([''=>'Все'] + RecognitionWorker::STATES as $key=>$label): ?>
		<?= Html::a($label, ['index','state'=>$key], ['class'=>'nav-link'.($key === $state ? ' active' : '')]) ?>
	<?php endforeach ?>
</nav>
<?php if (!$jobs): ?>
	<p>Заданий с таким статусом нет.</p>
<?php endif ?>
<?php foreach ($jobs as $job):
	$input = $decode($job['input']);
	$result = $decode($job['result']);
	$context = $decode($job['context']);
	$history = $decode($job['history']);
	?>
	<section class="border rounded p-3 mb-3">
		<h2 class="h5"><?= $encode($input[0]['name']) ?> · <?= $encode($input[0]['publisher']) ?></h2>
		<p>
			<strong><?= $encode(RecognitionWorker::STATES[$job['state']]) ?></strong>
			· <?= $encode($job['stage']) ?> · <?= $job['profile'] === 'extended' ? 'Расширенный профиль' : 'Базовый профиль' ?>
			· Попыток <?= (int)$job['attempts'] ?> · <?= $encode($job['updated_at']) ?> UTC
		</p>
		<p class="<?= $job['state'] === 'failed' ? 'text-danger' : 'text-body' ?>"><?= $encode($job['note']) ?></p>
		<details class="mb-2"><summary>Источники и версии (<?= count($input) ?>)</summary>
			<ul>
				<?php foreach ($input as $row): ?>
					<li><?= $encode($row['source_uuid']) ?> · <?= $encode($row['version'] ?? 'Версия не передана') ?> · <?= (int)$row['count'] ?> ОС</li>
				<?php endforeach ?>
			</ul>
		</details>
		<?php if ($result): ?>
			<h3 class="h6"><?= $result['action'] === 'create' ? 'Новая карточка' : 'Изменение '.$encode($result['candidate_uuid']) ?></h3>
			<p><?= $encode($result['explanation']) ?> <?= $result['review'] ? 'Модель рекомендует проверку.' : '' ?></p>
			<?php if ($result['action'] === 'extend'): ?>
				<p>Существующие правила сохраняются. Описания и ссылки заполняются только в пустых полях.
					Название и производитель будут взяты из предложения.</p>
			<?php endif ?>
			<?php if ($input[0]['publisher']): ?>
				<p>Если в словаре нет издателя «<?= $encode($input[0]['publisher']) ?>», при утверждении он будет привязан
					к производителю «<?= $encode($result['attributes']['manufacturer']) ?>».</p>
			<?php endif ?>
			<pre class="text-wrap text-break"><?= $encode(json_encode(['attributes'=>$result['attributes'],'rules'=>$result['rules']],
				JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?></pre>
		<?php endif ?>
		<details class="mb-2"><summary>Сравнить с кандидатами</summary>
			<pre class="text-wrap text-break"><?= $encode(json_encode($context['candidates'] ?? [],
				JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?></pre>
		</details>
		<details class="mb-2"><summary>История и предыдущие ответы</summary>
			<pre class="text-wrap text-break"><?= $encode(json_encode($history,
				JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?></pre>
		</details>
		<?php if (in_array($job['state'],['review','failed'],true)): ?>
			<?= Html::beginForm(['decide'],'post') ?>
			<?= Html::hiddenInput('job_hash',$job['job_hash']).Html::hiddenInput('version',$job['version']) ?>
			<?= Html::textInput('reason','',['class'=>'form-control mb-2','required'=>true,'maxlength'=>1024,'placeholder'=>'Причина решения']) ?>
			<?php if ($result): ?>
				<?= Html::submitButton('Утвердить',['name'=>'action','value'=>'approve','class'=>'btn btn-success']) ?>
				<?= Html::submitButton($job['profile'] === 'basic' ? 'Отклонить и запросить расширенный профиль' : 'Передать на ручной разбор',
					['name'=>'action','value'=>'reject','class'=>'btn btn-outline-danger']) ?>
			<?php endif ?>
			<?= Html::submitButton('Вернуть в очередь',['name'=>'action','value'=>'retry','class'=>'btn btn-outline-primary']) ?>
			<?= Html::endForm() ?>
		<?php endif ?>
	</section>
<?php endforeach ?>
<?= LinkPager::widget(['pagination'=>$pages]) ?>
