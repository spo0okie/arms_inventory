<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var array $pairs */
/** @var array|null $installation */

$this->title = 'Возможные дубли ПО';
$this->params['breadcrumbs'][] = ['label'=>'ПО','url'=>['/soft/index']];
$this->params['breadcrumbs'][] = $this->title;
?>
<h1><?= Html::encode($this->title) ?></h1>
<?php if (!$installation): ?>
	<div class="alert alert-info">Сначала задайте роль инсталляции и назначьте UUID карточкам.</div>
<?php else: ?>
	<?= Html::beginForm(['review'], 'get', ['class'=>'d-flex align-items-end flex-wrap gap-2 mb-4']) ?>
	<?php foreach (['id'=>'ID источника','target'=>'ID приёмника'] as $name=>$label): ?>
		<label><?= $label ?><?= Html::input('number', $name, null, ['min'=>1,'required'=>true,'class'=>'form-control']) ?></label>
	<?php endforeach ?>
	<?= Html::submitButton('Сравнить карточки', ['class'=>'btn btn-outline-primary']) ?>
	<?= Html::endForm() ?>
	<?php if (!$pairs): ?>
		<p>Нет пар для разбора. Поиск учитывает только карточки с UUID.</p>
	<?php else: ?>
		<p>Показано до 100 пар с наибольшей оценкой. Оценка определяет порядок проверки. Решение принимает администратор.</p>
		<ul class="list-group">
		<?php foreach ($pairs as $pair):
			$left = $pair['left'];
			$right = $pair['right'];
			$assessment = $pair['assessment'];
		?>
			<li class="list-group-item d-flex gap-3 justify-content-between align-items-center flex-wrap">
				<div>
					<strong><?= Html::encode($left['manufacturer'].' '.$left['descr']) ?></strong>
					<small class="text-muted">#<?= (int)$left['id'] ?></small> /
					<strong><?= Html::encode($right['manufacturer'].' '.$right['descr']) ?></strong>
					<small class="text-muted">#<?= (int)$right['id'] ?></small>
					<div><?= (int)$pair['score'] ?>/100 · <?= Html::encode(implode(', ', $pair['reasons'])) ?></div>
					<?php if ($assessment): ?>
						<div>ИИ <?= (int)$assessment['score'] ?>/100 · <?= Html::encode($assessment['reason']) ?></div>
					<?php endif ?>
				</div>
				<?= Html::a('Проверить пару', ['review','id'=>$left['id'],'target'=>$right['id']], ['class'=>'btn btn-outline-primary']) ?>
			</li>
		<?php endforeach ?>
		</ul>
	<?php endif ?>
<?php endif ?>
