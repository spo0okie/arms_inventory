<?php

namespace app\tests\_support;

use Yii;
use yii\log\Logger;

/** Подсчёт SQL на отдельном участке подготовки или вывода таблицы. */
trait GridQueryCountTrait
{
	/** Читаем настоящий каталог и применяем только обработчики выбранных колонок. */
	private function prepareGridColumns(string $file,array $rows,array $visible): array
	{
		$columns=(function () use ($file) {
			return require Yii::getAlias("@app/$file/columns.php");
		})->call(Yii::$app->view);
		foreach ($visible as $key) {
			if (isset($columns[$key]['preparePage'])) $columns[$key]['preparePage']($rows);
		}
		return $columns;
	}

	/** Считает исполненные команды до фильтрации профилей логгером Codeception. */
	private function queryCount(callable $read): int
	{
		$logger=Yii::getLogger();
		$counter=new class($logger) extends Logger {
			public int $count=0;

			/** Временный счётчик не регистрирует собственный обработчик завершения PHP. */
			public function __construct(private Logger $target) {}

			/** Считаем начало профиля после проверки кэша, сохраняя штатную обработку сообщений. */
			public function log($message,$level,$category='application'): void
			{
				if ($level===self::LEVEL_PROFILE_BEGIN && in_array($category,$this->dbEventNames,true)) {
					$this->count++;
				}
				$this->target->log($message,$level,$category);
			}
		};
		$profiling=Yii::$app->db->enableProfiling;
		try {
			Yii::setLogger($counter);
			Yii::$app->db->enableProfiling=true;
			$read();
			return $counter->count;
		} finally {
			Yii::setLogger($logger);
			Yii::$app->db->enableProfiling=$profiling;
		}
	}
}
