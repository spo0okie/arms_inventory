<?php

namespace app\console\commands;

use app\components\softHub\RecognitionWorker;
use Throwable;
use Yii;
use yii\console\{Controller, ExitCode};

/** Обработка наблюдений включается отдельно от синхронизации справочника. */
final class SoftHubWorkerController extends Controller
{
	/** Обработать ограниченную порцию неизвестных отпечатков текущей очереди. */
	public function actionRun(?int $limit = null): int
	{
		return $this->process($limit, false);
	}

	/** Явный запрос оценки ещё не разобранных пар у модели. Ничего не сливает. */
	public function actionAssess(int $limit = 1): int
	{
		return $this->process($limit, true);
	}

	private function process(?int $limit, bool $pairs): int
	{
		try {
			$count = (new RecognitionWorker(Yii::$app->db))->run($limit,$pairs);
			$this->stdout($count === null ? "Очередь уже занята.\n" : "Обработано заданий — $count.\n");
			return ExitCode::OK;
		} catch (Throwable $e) {
			$this->stderr(RecognitionWorker::error($e)."\n");
			return ExitCode::UNSPECIFIED_ERROR;
		}
	}
}
