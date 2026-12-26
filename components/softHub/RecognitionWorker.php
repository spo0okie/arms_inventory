<?php

namespace app\components\softHub;

use app\components\llm\LlmClient;
use DomainException;
use RuntimeException;
use Throwable;
use Yii;
use yii\db\{Connection, Query};
use yii\mutex\MysqlMutex;

/** Последовательная очередь. Сетевой запрос не удерживает транзакцию каталога. */
final class RecognitionWorker
{
	public const LOCK = 'soft-hub-worker/run';
	public const STATES = ['pending'=>'Ожидает','running'=>'Выполняется','review'=>'На проверке','done'=>'Обработано','failed'=>'Сбой'];
	private Recognition $service;
	private bool $running = false;

	/** Единый обработчик для хаба и автономного режима. */
	public function __construct(private Connection $db, ?LlmClient $client = null)
	{
		$this->service = new Recognition($db, $client);
	}

	/** Возвращает число попыток, null при занятой очереди. Оценка пар включается отдельным явным вызовом. */
	public function run(?int $limit = null, bool $pairs = false): ?int
	{
		$config = Yii::$app->params['soft.hub.worker'] ?? [];
		if (($config['enabled'] ?? false) !== true) throw new DomainException('Фоновый обработчик отключён.');
		$limit = min($limit ?? 100, max(1, (int)($config['batch'] ?? 5)), 100);
		if ($limit < 1) throw new DomainException('Лимит должен быть положительным.');
		$mutex = new MysqlMutex(['db'=>$this->db,'autoRelease'=>false]);
		if ($this->running || !$mutex->acquire(self::LOCK, 0)) return null;
		$this->running = true;
		try {
			$this->assertLock();
			$owner = RecognitionApproval::owner($this->db);
			if (!$owner['hub_uuid']) WriteGuard::run($this->db, fn()=>Identity::ensureLocal($this->db));
			$count = 0;
			if ($pairs) {
				$search = new Candidates($this->db);
				foreach ($search->pairs($limit, true) as $pair) {
					[$score,$reason] = $this->service->assess($pair);
					$this->assertLock();
					$search->assess($pair, $score, $reason);
					$count++;
				}
				return $count;
			}
			$jobs = (new Query())->from('soft_hub_jobs');
			foreach ((clone $jobs)->where(['state'=>'running'])->all($this->db) as $job) {
				$this->transition($job, 'failed','interrupted','Предыдущий процесс не завершил задачу.');
			}
			$this->collect($owner);
			foreach ($jobs->where(['state'=>'pending'])->orderBy('updated_at, job_hash')->limit($limit)->all($this->db) as $job) {
				$this->process($job);
				$count++;
			}
			return $count;
		} finally {
			$this->running = false;
			$mutex->release(self::LOCK);
		}
	}

	private function assertLock(): void
	{
		// Проверяем фактического владельца на сервере, не только флаг локального экземпляра MysqlMutex.
		$sql = 'SELECT IS_USED_LOCK(LEFT(CONCAT(DATABASE(), SHA1(:name)),64)) = CONNECTION_ID()';
		if ($this->running && !$this->db->createCommand($sql, [':name'=>self::LOCK])->queryScalar()) {
			throw new RuntimeException('Потеряна блокировка очереди. Обработка остановлена.');
		}
	}

	private function collect(array $owner): void
	{
		RecognitionCheck::reset();
		if ($owner['hub_uuid']) {
			$rows = (new Query())->select(['source_uuid','name','publisher','version','count'])
				->from('soft_hub_observations')->where(['known'=>0])->orderBy('fingerprint, source_uuid')->each(200, $this->db);
		} else {
			$comps = (new Query())->select('raw_soft')->from('comps')->where(['not',['raw_soft'=>null]]);
			$raw = (function () use ($comps) {
				foreach ($comps->each(25, $this->db) as $row) yield $row['raw_soft'];
			})();
			$rows = Observations::unknown($raw, Observations::masks(Yii::$app->params['soft.export_filter'] ?? ''));
		}
		$groups = [];
		foreach ($rows as $item) {
			$key = Catalog::hash([$item['name'],$item['publisher']]);
			$groups[$key][] = $item + ['source_uuid'=>$owner['uuid']];
		}
		foreach ($groups as $key=>$items) {
			$job = $this->find($key);
			if ($job && !in_array($job['state'], ['pending','done'], true)) continue;
			$this->assertLock();
			$input = self::encode($items);
			if (!$job) {
				$this->db->createCommand()->insert('soft_hub_jobs', [
					'job_hash'=>$key,'input'=>$input,'updated_at'=>gmdate('Y-m-d H:i:s'),
				])->execute();
			} elseif ($job['input'] !== $input || $job['state'] === 'done') {
				// После импорта нового источника сначала снова проверяем известность, без расхода токенов.
				$this->transition($job, 'pending','collected','Новые наблюдения.', ['input'=>$input]);
			}
		}
	}

	private function process(array $job): void
	{
		$this->transition($job,'running','recheck','Повторное распознавание.', ['attempts'=>$job['attempts']+1]);
		try {
			RecognitionCheck::reset();
			$input = self::decode($job['input']);
			$unknown = [];
			foreach ($input as $row) {
				if (Observations::known($row)) $this->ack([$row]);
				else $unknown[] = $row;
			}
			if (!$unknown) {
				$this->transition($job,'done','known','Уже распознано актуальным каталогом.');
				return;
			}
			$context = $this->service->context($unknown[0]['name'], $unknown[0]['publisher'], array_column($unknown,'version'));
			$reuse = $job['result'] && $job['context'] === self::encode($context);
			$this->transition($job,'running','candidates','Подобрано карточек — '.count($context['candidates']), [
				'context'=>self::encode($context), 'result'=>$reuse ? $job['result'] : null,
			]);
			$result = $reuse ? self::decode($job['result']) : $this->service->propose($context, $job['profile']);
			$this->transition($job,'running','proposal',$result['explanation'],['result'=>self::encode($result)]);
			try {
				$this->approve($job,'ARMS','Проверка распознавания пройдена.',false);
			} catch (DomainException $e) {
				$this->transition($job,'review','validation',$e->getMessage());
			}
		} catch (Throwable $e) {
			// Не записывать HTTP-заголовки, промпт и параметры SQL в сообщение оператора.
			$this->transition($job,'failed','error',self::error($e));
		}
	}

	/** Понятная ошибка без текста исключения транспорта. */
	public static function error(Throwable $e): string
	{
		if ($e instanceof DomainException) return $e->getMessage();
		if ($e instanceof \JsonException) return 'Модель вернула некорректный JSON.';
		if ($e instanceof \GuzzleHttp\Exception\GuzzleException) return 'Сервис ИИ недоступен или истекло время ожидания.';
		return 'Не удалось обработать задачу ('.get_class($e).').';
	}

	private function ack(array $rows): void
	{
		$this->assertLock();
		$this->db->createCommand()->update('soft_hub_observations', ['known'=>1],
			['fingerprint'=>array_map([Observations::class,'key'], $rows)])->execute();
	}

	private function approve(array $job, string $actor, string $reason, bool $manual): void
	{
		$this->assertLock();
		WriteGuard::run($this->db, function (WriteGuard $guard) use ($job,$actor,$reason,$manual) {
			$uuid = RecognitionApproval::apply($this->db, $guard, self::decode($job['context']), self::decode($job['result']), $manual);
			$this->ack(self::decode($job['input']));
			$this->transition($job, 'done', 'approved', $reason.' UUID '.$uuid, [], $actor);
		});
	}

	/** Решение только для версии, которую действительно видел администратор. */
	public function decide(string $key, int $version, string $action, string $actor, string $reason): void
	{
		RecognitionApproval::owner($this->db);
		$job = $this->find($key);
		if (!$job || (int)$job['version'] !== $version || !in_array($job['state'], ['failed','review'], true)) {
			throw new DomainException('Состояние задания изменилось. Обновите список.');
		}
		if (trim($actor) === '' || trim($reason) === '' || mb_strlen($reason)>1024) {
			throw new DomainException('Обязательны автор и причина до 1024 символов.');
		}
		if ($action === 'approve' && $job['result']) {
			$this->approve($job,$actor,$reason,true);
		} elseif ($action === 'retry') {
			$this->transition($job,'pending','retry',$reason,[],$actor);
		} elseif ($action === 'reject' && $job['result']) {
			if ($job['profile'] === 'basic') {
				$this->transition($job,'pending','escalated',$reason,['profile'=>'extended','result'=>null],$actor);
			} else {
				$this->transition($job,'review','manual',$reason,['result'=>null],$actor);
			}
		} else {
			throw new DomainException('Недоступное действие для текущего задания.');
		}
	}

	private function find(string $key): array|false
	{
		return (new Query())->from('soft_hub_jobs')->where(['job_hash'=>$key])->one($this->db);
	}

	private function transition(array &$job, string $state, string $stage, string $note, array $fields=[], string $actor='ARMS'): void
	{
		$history = self::decode($job['history'] ?? '[]');
		$time = gmdate('Y-m-d H:i:s');
		$event = compact('state','stage','note','actor','time') + ['profile'=>$job['profile']];
		if ($stage === 'proposal') $event['result'] = self::decode($fields['result']);
		$history[] = $event;
		$data = compact('state','stage','note') + $fields + [
			'updated_at'=>$time,'history'=>self::encode($history),'version'=>$job['version']+1,
		];
		$this->assertLock();
		$updated = $this->db->createCommand()->update('soft_hub_jobs', $data,
			['job_hash'=>$job['job_hash'],'version'=>$job['version']])->execute();
		if ($updated !== 1) throw new DomainException('Задание изменилось, обновите список.');
		$job = $data + $job;
	}

	private static function encode(array $value): string
	{
		return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
	}

	private static function decode(string $value): array
	{
		return json_decode($value, true, 32, JSON_THROW_ON_ERROR);
	}
}
