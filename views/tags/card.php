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


$textColor = $model->getTextColor();
$corner = $static_view ? '' : CornerWidget::widget(['model'=>$model,'archivedOptions'=>['reload'=>true]]);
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
		<?= $corner ?>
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
