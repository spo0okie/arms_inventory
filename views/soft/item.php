<?php
/** Элемент софта
 * Created by PhpStorm.
 * User: spookie
 * Date: 04.11.2018
 * Time: 15:03
 */
use app\components\ItemObjectWidget;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $model \app\models\Soft */

if (!isset($static_view)) $static_view=false;
if (!isset($show_vendor)) $show_vendor=false;
if (!isset($hitlist)) $hitlist=null;
if (!isset($noDelete)) $noDelete=false;	//noDelete=true отключает не только корзину,
										//но и расчет обратных ссылок (важно в длинных списках)


if (is_object($model)) {
	if (!isset($name)) {
		// Самостоятельная подпись сохраняет полное название карточки.
		$vendor = $show_vendor ? ($model->manufacturer->name ?? '') : '';
		$name = Html::encode($vendor === '' ? $model->descr : $vendor.' '.$model->descrWithoutVendorPrefix);
	}
	$ttipUrl=Url::to([
		'/soft/ttip',
		'id'=>$model->id,
		'hitlist'=>$hitlist
	]);
	echo ItemObjectWidget::widget([
		'show_archived'=>$show_archived??null, // Учитываем явный режим списка.
		'model'=>$model,
		'name'=>$name,
		'static'=>$static_view,
		'noDelete'=>$noDelete,
		'url'=>isset($viewTab)?['/soft/view','id'=>$model->id,'tab'=>$viewTab]:null,
		'ttipUrl'=>$ttipUrl,
	]);
}
