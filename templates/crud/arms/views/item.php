<?php

/** @var yii\gii\generators\crud\Generator $generator */

echo "<?php\n";
?>

use app\components\ItemObjectWidget;
use yii\helpers\Html;

/** @var <?= ltrim($generator->modelClass,'\\') ?> $model */

if (empty($model)) {
	echo 'Отсутствует';
	return;
}

// Подпись из модели — обычный текст, вызывающий вид может передать готовую разметку.
echo ItemObjectWidget::widget([
	'model'=>$model,
	'name'=>$name??Html::encode($model-><?= $generator->getNameAttribute() ?>),
	'static'=>$static_view??false,
	'show_archived'=>$show_archived??null,
	'archived_class'=>'text-decoration-line-through',
	'modal'=>true,
	'noDelete'=>true,
	'noSpaces'=>true,
]);
