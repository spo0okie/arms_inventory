<?php
/** Сообщение для страницы и всплывающей подсказки удалённого объекта. */
use yii\helpers\Html;

/** @var array $journal */
$this->title='Объект удалён';
?>
<div class="alert alert-warning mb-0">
	<strong><?= $this->title ?></strong>
	<?= Html::a('Открыть журнал изменений',$journal,['class'=>'alert-link ms-2']) ?>
</div>
