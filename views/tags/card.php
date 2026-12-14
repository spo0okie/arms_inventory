<?php

use app\components\ModelFieldWidget;

/**
 * Карточка тега для view и tooltip
 *
 * @var yii\web\View $this
 * @var app\models\Tags $model
 * @var $static_view
 */


$textColor = $model->getTextColor();
?>

<div class="tags-card d-flex">

	<div class="me-5">
		<h1>
			<?= $model->renderItem($this,[
				'static_view'=>$static_view,
				'noDelete'=>$static_view,
				'hideUndeletable'=>false,
			]) ?>
		</h1>
		<?php if (!$static_view): ?>
			<?= \app\components\HistoryWidget::widget(['model'=>$model]) ?>
		<?php endif ?>
		<?php if ($model->status_set): ?>
			<div><?= \yii\helpers\Html::encode(\app\models\SoftTagDecision::SETS[$model->status_set]) ?></div>
		<?php endif ?>

		<?= ModelFieldWidget::widget([
			'model' => $model,
			'field' => 'description',
			'title' => false
		]) ?>
	</div>

	<?= ModelFieldWidget::widget(['model' => $model, 'field' => 'links']) ?>

</div>
