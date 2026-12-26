<?php
/**
 * @link http://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license http://www.yiiframework.com/license/
 */

namespace app\console\commands;

use app\models\Comps;
use app\models\CompsRescanQueue;
use app\models\Soft;
use yii\db\Transaction;
use yii\mutex\MysqlMutex;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Консольный контроллер для управления записями компьютеров (Comps).
 *
 * Использование:
 *   yii comps/index
 *   yii comps/fix-dupes
 *   yii comps/resave
 *   yii comps/rescan [count]
 *   yii comps/find <name>
 */
class CompsController extends Controller
{
	/**
	 * Заглушка — точка входа контроллера.
	 *
	 * Использование: yii comps/index
	 *
	 * @return int ExitCode::OK
	 */
	public function actionIndex()
	{
		return ExitCode::OK;
	}
	

	/**
	 * Находит и поглощает дублирующиеся записи ПК без привязки к домену (domain_id IS NULL).
	 *
	 * Для каждого ПК с domain_id ищет дубликаты по имени без domain_id
	 * и вызывает absorbComp() для их слияния.
	 *
	 * Использование: yii comps/fix-dupes
	 *
	 * @return int ExitCode::OK
	 */
	public function actionFixDupes()
	{
		if (is_array($comps= Comps::find()->all()))
			foreach ($comps as $comp)
				if ($comp->domain_id && is_array($dupes=$comp->dupes) && count($dupes)) {
					foreach ($dupes as $dupe) if (!$dupe->domain_id) {
						echo "{$comp->domainName} absorbing {$dupe->domainName}\n";
						$comp->absorbComp($dupe);
					}
				}
			
		return ExitCode::OK;
	}
	
	/**
	 * Пересохраняет все записи ПК через silentSave() без запуска событий истории.
	 *
	 * Применяется для массового пересчёта вычисляемых полей.
	 *
	 * Использование: yii comps/resave
	 *
	 * @return int ExitCode::OK
	 */
	public function actionResave()
	{
		foreach (Comps::find()->all() as $comp) {
			/** @var Comps $comp */
			//пересчёт полей должен включать и рескан ПО, иначе в отложенном
			//режиме (soft.deferred_rescan) save() скан пропустит
			$comp->forceRescan=true;
			$comp->silentSave();
		}
		
		return ExitCode::OK;
	}

	/**
	 * Одна порция очереди. Для таймера запускать yii comps/rescan 5.
	 * @param int $count Максимум ОС за запуск.
	 */
	public function actionRescan($count=100): int
	{
		if (!filter_var($count, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])) {
			$this->stderr("Количество ОС должно быть положительным целым числом.\n");
			return ExitCode::USAGE;
		}
		$mutex = new MysqlMutex();
		$key = 'comps/rescan';
		if (!$mutex->acquire($key)) {
			$this->stdout("rescan busy\n");
			return ExitCode::OK;
		}

		try {
			$start = microtime(true);
			$done = $failed = 0;
			$batch = CompsRescanQueue::batch((int)$count);
			Soft::resetRecognitionCache();
			foreach ($batch as $id=>$jobs) {
				try {
					if ($this->rescanComp($id, $jobs)) $done++;
				} catch (\Throwable $e) {
					$failed++;
					$this->stderr("rescan comps_id=$id failed: ".$e->getMessage()."\n");
					CompsRescanQueue::retryLater($jobs);
				}
			}
			$stats = CompsRescanQueue::find()->select([
				'pending'=>'COUNT(DISTINCT comps_id)',
				'age'=>'TIMESTAMPDIFF(SECOND, MIN(updated_at), NOW())',
			])->asArray()->one();
			$this->stdout(sprintf("rescan done=%d failed=%d seconds=%.3f pending=%d oldest_seconds=%s\n",
				$done, $failed, microtime(true)-$start, $stats['pending'], $stats['age'] ?? '-'));
			return $failed ? ExitCode::UNSPECIFIED_ERROR : ExitCode::OK;
		} finally {
			$mutex->release($key);
		}
	}

	/** Сохранение установок и подтверждение снимка коммитятся вместе. */
	private function rescanComp(int $id, array $jobs): bool
	{
		// В READ COMMITTED подтверждение пропустит уже заменённые строки даже
		// при innodb_snapshot_isolation=ON. Отпечаток защищён блокировкой ОС.
		return Comps::getDb()->transaction(function ($db) use ($id, $jobs) {
			// Та же блокировка, что в SoftHits::syncForComp, но до чтения отпечатка.
			$db->createCommand('SELECT id FROM comps WHERE id=:id FOR UPDATE', [':id'=>$id])->queryScalar();
			if (!CompsRescanQueue::find()->where(['id'=>$jobs])->exists()) return false;
			$comp = Comps::findOne($id);
			if (!$comp) throw new \RuntimeException('ОС не найдена');
			$this->stdout($comp->fqdn."\n");
			if (!$comp->rescanQueued($jobs)) {
				throw new \RuntimeException('Рескан не выполнен. '.implode(' ', $comp->getFirstErrors()));
			}
			return true;
		}, Transaction::READ_COMMITTED);
	}

	/**
	 * Ищет ПК по имени (любому формату) и выводит его числовой идентификатор.
	 *
	 * Использует Comps::findByAnyName() для поиска по всем вариантам имени.
	 * При успехе выводит ID в stdout и возвращает OK,
	 * при отсутствии записи — возвращает UNAVAILABLE.
	 *
	 * Использование: yii comps/find <name>
	 *
	 * @param string $name Имя ПК (hostname, FQDN или любой поддерживаемый формат)
	 * @return int ExitCode::OK при успехе, ExitCode::UNAVAILABLE если ПК не найден
	 */
	public function actionFind($name)
	{
		if (is_object($comp= Comps::findByAnyName($name))) {
			/** @var Comps $comp */
			echo "{$comp->id}\n";
			return ExitCode::OK;
		}
		return ExitCode::UNAVAILABLE;
	}
}
