<?php

use yii\helpers\Html;

/** @var app\models\SoftVersionTagRule $model */
$this->title = 'Редактирование правила тегирования версий';
?>
<h1><?= Html::encode($this->title) ?></h1>
<?= $this->render('_form', [
	'model'=>$model, 'returnUrl'=>$returnUrl, 'modalParent'=>$modalParent ?? null,
]) ?>
