<?php

namespace app\console\commands;

use app\components\softHub\{Candidates, Identity, WriteGuard};
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/** Ручная подготовка автономного справочника и периодическая проверка дублей. */
final class SoftHubDuplicatesController extends Controller
{
	/** Явное назначение UUID ранее созданным автономным карточкам. */
	public function actionPrepare(): int
	{
		$db = Yii::$app->db;
		WriteGuard::run($db, static function () use ($db) {
			Identity::ensureLocal($db);
		});
		$this->stdout("Назначены недостающие локальные UUID.\n");
		return ExitCode::OK;
	}

	/** Новый разбор после импорта или обработки очереди. Без автоматического слияния и вызовов ИИ. */
	public function actionScan(int $limit = 100): int
	{
		if ($limit < 1 || $limit > 1000) return ExitCode::USAGE;
		$count = (new Candidates(Yii::$app->db))->scan($limit);
		$this->stdout("Новых пар для проверки в soft-hub/index — $count.\n");
		return ExitCode::OK;
	}
}
