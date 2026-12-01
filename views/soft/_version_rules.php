<?php

use app\controllers\SoftController;
use yii\helpers\Html;

$canEdit = SoftController::canEditVersionRules();
?>
<div class="mb-3">
	<?php if (!$versionRules): ?>
		<p class="text-muted">Правила тегирования пока не заданы.</p>
	<?php else: ?>
	<ul>
	<?php foreach ($versionRules as $rule):
		$parts = [$rule->formatLabel, ...$rule->conditionLabels()];
	?>
		<li><?= Html::encode('Присвоить тег «'.($rule->tag->name ?? 'Удалённый тег').'» установкам '.$model->descr.' — '.implode(', ', $parts)) ?>
		<?php if ($canEdit): ?>
			<?= Html::a('Изменить',['version-rule','id'=>$model->id,'ruleId'=>$rule->id]) ?>
			<?= Html::a('Удалить',['delete-version-rule','id'=>$model->id,'ruleId'=>$rule->id],[
				'data-method'=>'post','data-confirm'=>'Удалить правило тегирования для всех связанных продуктов?',
			]) ?>
		<?php endif ?>
		</li>
	<?php endforeach ?>
	</ul>
	<?php endif ?>
	<?php if ($canEdit) echo Html::a('Добавить правило',['version-rule','id'=>$model->id],['class'=>'btn btn-outline-primary']); ?>
</div>
