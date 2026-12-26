<?php

namespace app\console\commands;

use app\components\softHub\HubPush;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/** Добровольная отправка отфильтрованных неизвестных отпечатков. */
final class SoftHubPushController extends Controller
{
	/** Пытается передать одну пачку. Ошибка не продвигает подтверждённую позицию. */
	public function actionSend(): int
	{
		$db = Yii::$app->db;
		$state = [$db->enableLogging,$db->enableProfiling];
		$db->enableLogging = $db->enableProfiling = false;
		try {
			$count = HubPush::send($db);
			$this->stdout("Подтверждено наблюдений: $count.\n");
			return ExitCode::OK;
		} catch (\Throwable $error) {
			$message = in_array($error::class, [\DomainException::class, \RuntimeException::class], true)
				? $error->getMessage() : 'Ошибка подготовки или подтверждения пачки.';
			$this->stderr($message."\n");
			return ExitCode::UNSPECIFIED_ERROR;
		} finally {
			[$db->enableLogging,$db->enableProfiling] = $state;
		}
	}

	/** Без сети и вывода содержимого пачки, даже если отправка выключена. */
	public function actionStatus(): int
	{
		try {
			$status = HubPush::status(Yii::$app->db);
			$this->stdout(json_encode($status, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n");
			return $status['error'] ? ExitCode::CONFIG : ExitCode::OK;
		} catch (\Throwable) {
			$this->stderr("Не удалось прочитать состояние обмена. Проверьте миграции и входные данные.\n");
			return ExitCode::UNSPECIFIED_ERROR;
		}
	}
}
