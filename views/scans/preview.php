<?php
/** Изображения открываются из общей миниатюры, PDF остаются встроенными. */
use yii\helpers\Html;

/** @var app\models\Scans $model */
if (strtolower($model->format ?? '')!=='pdf') {
	echo $this->render('/scans/thumb',['model'=>$model,'static_view'=>true]);
	return;
}
if (!$model->fileExists) {
	echo Html::tag('div','Файл '.Html::encode($model->shortFname).' не обнаружен!');
	return;
}

// Большой PDF загружаем только по запросу.
$load=isset($show_preview_max_size)?$model->fileSize<$show_preview_max_size:($show_preview??false);
?>
<div class="scan-pdf">
	<?php if (!$load): ?>
		<button type="button" class="btn btn-default" onclick="const frame=this.parentNode.querySelector('iframe'); frame.src=frame.dataset.src; frame.hidden=false; this.hidden=true">
			<span class="far fa-eye"></span> Показать PDF
		</button>
		<?= Html::a('Скачать',$model->url,['class'=>'btn btn-default','download'=>true]) ?>
	<?php endif; ?>
	<?= Html::tag('iframe','',[
		'class'=>'scan-pdf-preview',
		'title'=>$model->shortFname,
		'hidden'=>!$load,
		$load?'src':'data-src'=>$model->url,
	]) ?>
</div>
