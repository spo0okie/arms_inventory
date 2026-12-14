<?php

namespace app\tests\_support;

use yii\base\Event;
use yii\db\BaseActiveRecord;

/** Считает загрузки моделей из БД на выбранном участке действия или теста. */
final class GridModelCounter
{
	/** Возвращает число вызовов afterFind по классам, включая повторные загрузки того же ID. */
	public static function measure(callable $read): array
	{
		$models=[];
		$count=static function (Event $event) use (&$models) {
			$class=get_class($event->sender);
			$models[$class]=($models[$class]??0)+1;
		};
		// Прототипы, модели поиска и массивы asArray() не проходят через afterFind().
		Event::on(BaseActiveRecord::class,BaseActiveRecord::EVENT_AFTER_FIND,$count);
		try {
			$read();
			arsort($models);
			return $models;
		} finally {
			Event::off(BaseActiveRecord::class,BaseActiveRecord::EVENT_AFTER_FIND,$count);
		}
	}
}
