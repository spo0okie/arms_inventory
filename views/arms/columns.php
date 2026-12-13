<?php

use app\components\ListObjectsWidget;
use app\models\Techs;
use yii\helpers\Html;

// Рабочее место наследует все колонки оборудования, включая настройки поиска.
$columns = require __DIR__.'/../techs/columns.php';

$columns['phone'] = [
	/** Загружаем аппараты и их типы только для видимой страницы АРМ с колонкой телефона. */
	'preparePage' => static function (array $arms): void {
		Techs::find()->findWith(['armTechs.model.type'],$arms);
	},
	/** Выводит ссылки на аппараты АРМ или внутренний номер сотрудника. */
	'value' => static function (Techs $arm) {
		$phones = $arm->voipPhones;
		// Само рабочее место тоже может быть телефонным аппаратом.
		if ($arm->isVoipPhone) {
			array_unshift($phones, $arm);
		}

		// Внутренний номер аппарата хранится в его комментарии.
		$phones = array_filter($phones, static fn(Techs $phone) => strlen($phone->comment ?? ''));
		if (!$phones) {
			$number = $arm->user?->Phone;
			return $number === null ? null : Html::encode($number);
		}

		return ListObjectsWidget::inline($phones, static fn(Techs $phone) => [
			'static_view' => true,
			'name' => Html::encode($phone->comment),
		], ' ');
	},
];

return $columns;

