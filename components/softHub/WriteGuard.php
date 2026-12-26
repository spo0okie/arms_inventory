<?php

namespace app\components\softHub;

use app\console\commands\SyncController;
use app\models\{CompsRescanQueue, ManufacturersDict, Soft};
use DomainException;
use RuntimeException;
use Throwable;
use Yii;
use yii\db\{Connection, Query, Transaction};
use yii\mutex\MysqlMutex;

/** Сериализация с существующими sync/soft и comps/rescan. Не заменяет окно обслуживания. */
final class WriteGuard
{
	private ?LinkTransfer $transfer = null;

	private function __construct(private Connection $db, private string $recovery) {}

	/** Общая транзакция с отдельным протоколом компенсации MyISAM. */
	public static function run(Connection $db, callable $work): mixed
	{
		if ($db !== Yii::$app->db || ($db->getTransaction() && !YII_ENV_TEST)) {
			throw new DomainException('Требуется отдельная транзакция основной БД.');
		}
		$mutex = new MysqlMutex(['db'=>$db]);
		$locks = [];
		try {
			foreach ([SyncController::class.'::actionSoft','comps/rescan'] as $name) {
				if (!$mutex->acquire($name)) throw new DomainException("Блокировка занята: $name");
				$locks[] = $name;
			}
			$file = Yii::getAlias('@runtime').'/hub-'.hash('sha256',$db->dsn).'.pending.json';
			if (is_file($file)) throw new DomainException("Требуется сверка незавершённого переноса: $file");
			$guard = new self($db, $file);
			$tx = $db->beginTransaction($db->getTransaction() ? null : Transaction::SERIALIZABLE);
			try {
				$result = $work($guard);
			} catch (Throwable $e) {
				$tx->rollBack();
				$guard->transfer?->compensate();
				$guard->archive('rollback');
				throw $e;
			}
			// Если соединение оборвалось на COMMIT, результат неизвестен. Оставить журнал оператору.
			$tx->commit();
			$guard->archive('commit');
			return $result;
		} finally {
			Soft::resetRecognitionCache();
			ManufacturersDict::resetCache();
			foreach (array_reverse($locks) as $name) $mutex->release($name);
		}
	}

	private function archive(string $outcome): void
	{
		if (is_file($this->recovery) && !rename($this->recovery, $this->recovery.'.'.Identity::generate().'.'.$outcome)) {
			throw new RuntimeException("Не удалось закрыть журнал MyISAM после $outcome.");
		}
	}

	/** Одна конечная карта на транзакцию, один файл восстановления. */
	public function transfer(array $map): void
	{
		if (!$map) return;
		if ($this->transfer) throw new DomainException('Повторный перенос в транзакции.');
		$tables = [...array_keys(Inventory::LINKS),'soft','scans','tags','tags_links','soft_components','soft_hub_bindings'];
		$engines = Catalog::engines($this->db, $tables);
		foreach ($engines as $name=>$engine) {
			if ($engine !== 'InnoDB' && $name !== 'soft_in_lists') throw new DomainException("Нет отката для $name.");
		}
		$this->transfer = new LinkTransfer($this->db, $map);
		$this->transfer->transfer($engines, $this->recovery);
	}

	/** Проверяем, что полные задания действительно записаны до фиксации ревизии. */
	public function enqueue(array $compIds): void
	{
		if (!$compIds) return;
		if (Catalog::engines($this->db, ['comps_rescan_queue'])['comps_rescan_queue'] !== 'InnoDB') {
			throw new DomainException('Очередь должна поддерживать откат.');
		}
		CompsRescanQueue::enqueue($compIds);
		$queued = (new Query())->select('comps_id')->from('comps_rescan_queue')
			->where(['comps_id'=>$compIds,'soft_id'=>null])->column($this->db);
		if (array_diff($compIds, $queued)) throw new RuntimeException('Не подтверждена постановка рескана.');
	}
}
