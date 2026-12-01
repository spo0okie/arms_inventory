<?php

use yii\helpers\Html;

/** @var app\models\SoftVersionTagRule $model */
$this->title = 'Новое правило тегирования версий';
?>
<h1><?= Html::encode($this->title) ?></h1>
<?= $this->render('_form', [
	'model'=>$model, 'rules'=>$rules, 'returnUrl'=>$returnUrl, 'modalParent'=>$modalParent ?? null,
]) ?>
