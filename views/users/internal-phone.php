<?php

use app\components\ListObjectsWidget;

/* @var $this yii\web\View */
/* @var $model app\models\Users */

if (is_object($model)) {
//разбиваем строку телефонов запятыми
	$phones=\app\helpers\StringHelper::explode($model->Phone,',',true,true);
//проверяем привязанное к пользователю оборудование
	foreach ($model->techs as $tech) {
		//если это телефон с указанным внутренним номером
		if ($tech->isVoipPhone && $tech->comment) {
			//ищем его номер в списке телефонов пользователя
			$pos=array_search(trim($tech->comment),$phones,true);
			if ($pos===false) {
				$phones[]=$tech;
			} else {
				$phones[$pos]=$tech;
			}
		}
	}
	// Текстовые номера и ссылки на аппараты выводятся в исходном порядке.
	echo ListObjectsWidget::inline($phones,static fn($tech)=>['static_view'=>true,'name'=>$tech->comment]);
}