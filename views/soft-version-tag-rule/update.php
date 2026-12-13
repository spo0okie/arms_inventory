<?php

use app\components\DeleteObjectWidget;
use yii\helpers\Html;

/** @var app\models\SoftVersionTagRule $model */
/** @var array $deleteUrl */
$this->title = 'Редактирование правила тегирования версий';
?>
<h1>
	<?= Html::encode($this->title) ?>
	<?= DeleteObjectWidget::widget([
		'model'=>$model, 'url'=>$deleteUrl,
		'options'=>['aria-label'=>'Удалить правило'],
		'confirmMessage'=>'Удалить правило тегирования для всех связанных продуктов?',
	]) ?>
</h1>
<?= $this->render('_form', [
	'model'=>$model, 'returnUrl'=>$returnUrl, 'modalParent'=>$modalParent ?? null,
]) ?>
