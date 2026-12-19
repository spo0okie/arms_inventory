<?php
/** Миниатюры страниц документа и встроенный просмотр PDF. */
/** @var \app\models\Contracts $model */
/** @var bool $static_view */
foreach ($model->scans as $scan) {
	// В подсказке для PDF тоже нужна только миниатюра.
	echo $this->render(($static_view??false)?'/scans/thumb':'/scans/preview',[
		'model'=>$scan,
		'static_view'=>true,
		'show_preview_max_size'=>Yii::$app->params['docs.max_preview_size'],
	]);
}
