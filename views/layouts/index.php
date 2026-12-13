<?php

use app\components\DynaGridWidget;
use app\components\ShowArchivedWidget;
use app\helpers\StringHelper;
use yii\bootstrap5\Html;
use yii\helpers\Url;
use yii\widgets\Pjax;

/* @var $this yii\web\View */
/* @var $model \app\models\base\ArmsModel */
/* @var $searchModel \app\models\base\ArmsModel */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $switchArchivedCount */

Url::remember();

$modelClass=get_class($model);
$searchClass=StringHelper::className($modelClass).'Search';
$classId=StringHelper::class2Id($modelClass);

if (!isset($additionalCreateButton)) $additionalCreateButton='';
if (!isset($additionalToolButton)) $additionalToolButton='';

$this->title = $modelClass::$indexTitle??$modelClass::$titles??$modelClass::$title??'Список';
//крошки собираются автоматически в layout (см. views/layouts/main.php)
$gridId=DynaGridWidget::resolveGridId($modelClass);
$pjax=$modelClass::$indexPjax??false;

// Если для создания нужна родительская запись, ведём к её выбору.
if (isset($modelClass::$indexCreateFrom)) {
	$source=$modelClass::$indexCreateFrom;
	$parentClass=$source['model'];
	$createButton=Html::tag('div',
		'<span class="fas fa-info-circle" aria-hidden="true"></span> '
		.Html::encode($source['hint']).' '
		.Html::a(Html::encode($parentClass::$titles),['/'.StringHelper::class2Id($parentClass).'/index'],['class'=>'alert-link']),
		['class'=>'alert alert-info py-1 px-2 mb-0 d-inline-block']
	);
} else {
	$createButton=Html::a($modelClass::$addButtonText??'Добавить',['create'],[
		'class'=>'btn btn-success',
		'data-pjax'=>0, // Форму создания открываем отдельной страницей.
		'title'=>$modelClass::$addButtonHint??null,
	]);
}

//если у нас есть разница от переключения флажка "архивные"
if (isset($switchArchivedCount)) {
	//считаем дельту
	$switchArchivedDelta=$switchArchivedCount-$dataProvider->totalCount;
	if ($switchArchivedDelta>0) $switchArchivedDelta='+'.$switchArchivedDelta;
} else {
	$switchArchivedDelta=null;
}

$filtered=false;
//если у нас есть фильтры, которые мы применили
if (isset(Yii::$app->request->get()[$searchClass])) {
	foreach (Yii::$app->request->get()[$searchClass] as $field) if ($field) $filtered=true;
}

?>
<div class="<?= $classId ?>-index">
	<?php
	// PJAX должен охватить и создание переключателя архива с URL текущих фильтров.
	if ($pjax) Pjax::begin(['id'=>$gridId.'-pjax','timeout'=>30000]);
	?>
	<?= DynaGridWidget::widget([
		'id' => $gridId,
		'header' => Html::encode($this->title),
		'columns' => require Yii::getAlias('@app').'/views/'.$classId.'/columns.php',
		'defaultOrder' => $modelClass::$defaultColumns??[],
		'createButton' => $createButton.$additionalCreateButton,
		'dataProvider' => $dataProvider,
		// Без Search метаданные нужны и на пустой странице, до загрузки первой строки.
		'model' => $searchModel??$model,
		'filterModel' => $searchModel??null,
		//тумблер архивных показываем ровно там, где контроллер их реально фильтрует
		//(ArmsBaseController::archivedSearchInit) - в том числе когда колонки archived
		//у модели нет, а архивность вычисляется (доступы: архивный ресурс/субъекты,
		//истекшее расписание). Иначе фильтр работает скрытно и записи молча пропадают
		'toolButton'=> $additionalToolButton
			.((is_object($searchModel??null)
				&& ($searchModel->hasAttribute('archived') || $searchModel->canSetProperty('archived')))?
			'<span class="p-2">'. ShowArchivedWidget::widget([			//то отображаем виджет
				'labelBadgeBg'=>$filtered?'bg-danger':'bg-secondary',
				'labelBadge'=>$switchArchivedDelta,
				'state'=>$searchModel->archived
			]).'<span>':''),
	]) ?>
	<?php if ($pjax) Pjax::end(); ?>
</div>
