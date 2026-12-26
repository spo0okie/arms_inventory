<?php

use app\controllers\SoftHubProposalController;
use yii\helpers\Html;

/** @var array $payload */
/** @var array $before */
/** @var bool $selectable */
/** @var string[] $accepted */
/** @var int|null $localId */
/** @var int|null $targetId */

$card = static function (?int $pk, string $uuid): string {
	$link = $pk ? Html::a('ПО #'.$pk, ['/soft/view','id'=>$pk]).' · ' : '';
	return $link.Html::tag('code', Html::encode($uuid));
};
?>
<div class="mb-2 text-break">
	<?= $card($localId, $payload['uuid']) ?>
	<?php if ($payload['kind'] === 'merge'): ?>
		→ <?= $card($targetId, $payload['target_uuid']) ?>
	<?php endif ?>
</div>
<small class="text-break text-muted">Базовая ревизия <?= Html::encode($payload['base_revision']) ?></small>
<?php foreach (SoftHubProposalController::FIELD_LABELS as $field=>$label):
	if (!array_key_exists($field, $payload['fields'])) continue;
?>
	<div class="border-top py-2 mt-2">
		<?php if ($selectable): ?>
			<label class="fw-semibold">
				<?= Html::checkbox('accepted[]', false, ['value'=>$field, 'class'=>'form-check-input']) ?>
				Принять поле «<?= $label ?>»
			</label>
		<?php else: ?>
			<strong><?= $label ?></strong>
			<?php if (in_array($field, $accepted, true)): ?><span class="text-success"> · Принято</span><?php endif ?>
		<?php endif ?>
		<div class="row g-2">
			<?php foreach (['В исходной ревизии'=>$before[$field] ?? null,'Предложено'=>$payload['fields'][$field]] as $heading=>$value): ?>
				<div class="col-md-6">
					<div class="text-muted"><?= $heading ?></div>
					<?php if ($value === null || $value === ''): ?>
						<em>Пусто</em>
					<?php else: ?>
						<pre class="text-wrap text-break mb-0"><?= Html::encode($value) ?></pre>
					<?php endif ?>
				</div>
			<?php endforeach ?>
		</div>
	</div>
<?php endforeach ?>
