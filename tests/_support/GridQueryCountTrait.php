<?php

namespace app\tests\_support;

use Yii;

/** Подсчёт SQL на отдельном участке подготовки или вывода таблицы. */
trait GridQueryCountTrait
{
	/** Измеряет только переданный участок, исключая сброс журнала в середине проверки. */
	private function queryCount(callable $read): int
	{
		$logger=Yii::getLogger();
		$interval=$logger->flushInterval;
		$profiling=Yii::$app->db->enableProfiling;
		try {
			$logger->flushInterval=0;
			Yii::$app->db->enableProfiling=true;
			$before=$logger->getDbProfiling()[0];
			$read();
			return $logger->getDbProfiling()[0]-$before;
		} finally {
			$logger->flushInterval=$interval;
			Yii::$app->db->enableProfiling=$profiling;
		}
	}
}
