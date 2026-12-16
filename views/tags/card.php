<?php

use app\components\ModelFieldWidget;
use app\components\widgets\page\CornerWidget;

/**
 * Карточка тега для view и tooltip
 *
 * @var yii\web\View $this
 * @var app\models\Tags $model
 * @var $static_view
 */
?>

<div class="tags-card d-flex flex-wrap column-gap-5">
	<?php if (!$static_view): ?>
		<?php // Угол относится ко всей шапке. При нехватке места он займёт первую строку. ?>
		<?= CornerWidget::widget(['model'=>$model,'archivedOptions'=>['reload'=>true]]) ?>
	<?php endif ?>

	<div>
		<h1>
			<?= $model->renderItem($this,[
				'item_class'=>'badge text-wrap text-break',
				'static_view'=>$static_view,
				'noDelete'=>$static_view,
				'hideUndeletable'=>false,
			]) ?>
		</h1>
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
