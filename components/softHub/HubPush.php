<?php

namespace app\components\softHub;

use DomainException;
use app\models\{ManufacturersDict, Soft};
use Yii;
use yii\db\Connection;
use yii\db\Query;

/** Пачка сохраняется до сети. Подтверждённые абсолютные значения обновляются после ответа. */
final class HubPush
{
	private static function client(Connection $db): array
	{
		$row = $db->createCommand('SELECT * FROM soft_hub_installations WHERE id=1 FOR UPDATE')->queryOne();
		if (!$row || !$row['hub_uuid'] || $row['hub_uuid'] === $row['uuid'] || !$row['revision']) {
			throw new DomainException('Отправка доступна только после приёмки клиентского каталога.');
		}
		return $row;
	}

	private static function rawRows(Connection $db): iterable
	{
		$query = (new Query())->select('raw_soft')->from('comps')->where(['<>','raw_soft',''])->orderBy('id');
		foreach ($query->each(100, $db) as $row) yield $row['raw_soft'];
	}

	private static function pending(Connection $db, string $hub, array $masks): ?array
	{
		$where = ['hub_uuid'=>$hub];
		$state = (new Query())->from('soft_hub_push')->where($where)->one($db);
		if ($state && $state['pending'] !== null) {
			$batch = json_decode($state['pending'], true, 16, JSON_THROW_ON_ERROR);
			Observations::validate($batch);
			$blocked = array_filter($batch['observations'], static fn($row)=>Observations::filtered($row, $masks));
			if (!$blocked) return $batch;
			// Старый ID нельзя переиспользовать с другим телом. Не меняем ни одного подтверждения.
			$db->createCommand()->update('soft_hub_push', ['pending'=>null], $where)->execute();
		}
		$batch = ['id'=>(int)($state['batch_id'] ?? 0)+1, 'observations'=>[]];
		foreach (self::changed($db, $hub, $masks) as $row) {
			$batch['observations'][] = $row;
			if (count($batch['observations']) >= Observations::LIMIT) break;
		}
		if (!$batch['observations']) return null;
		Observations::validate($batch);
		$db->createCommand()->upsert('soft_hub_push', $where + [
			'batch_id'=>$batch['id'], 'pending'=>json_encode($batch, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
			'created_at'=>gmdate('Y-m-d H:i:s'), 'last_error'=>null, 'failed_at'=>null,
		])->execute();
		return $batch;
	}

	private static function changed(Connection $db, string $hub, array $masks): array
	{
		if ($db !== Yii::$app->db) throw new DomainException('Нужна текущая БД распознавателя.');
		Soft::resetRecognitionCache();
		ManufacturersDict::resetCache();
		$rows = Observations::unknown(self::rawRows($db), $masks);
		$sent = (new Query())->select(['count','fingerprint'])->from('soft_hub_sent')
			->where(['hub_uuid'=>$hub])->indexBy('fingerprint')->column($db);
		foreach ($rows as $key=>$row) {
			if ((int)($sent[$key] ?? 0) === $row['count']) unset($rows[$key]);
		}
		return $rows;
	}

	/** Сверка текущих ключей без подготовки пачки или запроса к хабу. */
	public static function status(Connection $db): array
	{
		$local = Identity::installation($db);
		$hub = $local['hub_uuid'] ?? null;
		$state = (new Query())->from('soft_hub_push')->where(['hub_uuid'=>$hub])->one($db) ?: [];
		$pending = json_decode($state['pending'] ?? 'null', true, 16, JSON_THROW_ON_ERROR);
		unset($state['pending']);
		$changed = null;
		$error = null;
		if ($hub && $hub !== $local['uuid'] && $local['revision']) {
			try {
				$masks = Observations::masks(Yii::$app->params['soft.export_filter'] ?? '');
				$changed = count(self::changed($db, $hub, $masks));
			} catch (DomainException) {
				$error = 'invalid_filter';
			}
		}
		return [
			'enabled'=>(Yii::$app->params['soft.hub.push'] ?? false) === true,
			'installation'=>$local, 'batch'=>$state ?: null, 'pending_rows'=>count($pending['observations'] ?? []),
			'changed_keys'=>$changed, 'error'=>$error,
			'jobs'=>(new Query())->select(['COUNT(*)','state'])->from('soft_hub_jobs')
				->groupBy('state')->indexBy('state')->column($db),
			'rescan_comps'=>(int)(new Query())->from('comps_rescan_queue')->count('DISTINCT comps_id', $db),
		];
	}

	/** Одна пачка на вызов. Передача callable позволяет проверить потерю ответа без сети. */
	public static function send(Connection $db, ?callable $transport = null): int
	{
		if ((Yii::$app->params['soft.hub.push'] ?? false) !== true) {
			throw new DomainException('Отправка отпечатков выключена.');
		}
		$masks = Observations::masks(Yii::$app->params['soft.export_filter'] ?? '');
		[$client,$batch] = $db->transaction(static function () use ($db, $masks) {
			$client = self::client($db);
			return [$client,self::pending($db, $client['hub_uuid'], $masks)];
		});
		if (!$batch) return 0;
		$code = 'transport';
		try {
			$ack = $transport ? $transport($batch) : HubTransport::request('soft-hub-observations', $batch);
			$code = 'invalid_ack';
			if (($ack['id'] ?? null) !== $batch['id'] || ($ack['digest'] ?? null) !== Catalog::hash($batch)
				|| ($ack['source_uuid'] ?? null) !== $client['uuid'] || ($ack['hub_uuid'] ?? null) !== $client['hub_uuid']) {
				throw new DomainException('Неверное подтверждение пачки хабом.');
			}
		} catch (\Throwable $error) {
			$db->createCommand()->update('soft_hub_push', [
				'last_error'=>$code, 'failed_at'=>gmdate('Y-m-d H:i:s'),
			], ['and',['hub_uuid'=>$client['hub_uuid'],'batch_id'=>$batch['id']],['not',['pending'=>null]]])->execute();
			throw $error;
		}
		return $db->transaction(static function () use ($db, $client, $batch) {
			$current = self::client($db);
			if ($current['uuid'] !== $client['uuid'] || $current['hub_uuid'] !== $client['hub_uuid']) {
				throw new DomainException('Источник или хаб изменился.');
			}
			$hub = ['hub_uuid'=>$client['hub_uuid']];
			$updated = $db->createCommand()->update('soft_hub_push', [
				'pending'=>null, 'acknowledged_at'=>gmdate('Y-m-d H:i:s'), 'last_error'=>null, 'failed_at'=>null,
			], ['and',$hub,['batch_id'=>$batch['id']],['not',['pending'=>null]]])->execute();
			if (!$updated) return 0; // Поздний ответ на уже подтверждённую или снятую пачку.
			foreach ($batch['observations'] as $row) {
				$db->createCommand()->upsert('soft_hub_sent', $hub + [
					'fingerprint'=>Observations::key($row), 'count'=>$row['count'],
				])->execute();
			}
			return count($batch['observations']);
		});
	}
}
