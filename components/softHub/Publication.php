<?php

namespace app\components\softHub;

use DomainException;
use yii\db\{Connection, Query};

/** Снимок и полный журнал хаба публикуются одной вставкой в одной транзакции. */
final class Publication
{
	/** Последняя завершённая публикация или принятый клиентом выпуск. */
	public static function latest(Connection $db): ?array
	{
		$payload = (new Query())->select('payload')->from('soft_hub_releases')->orderBy('number DESC')->scalar($db);
		return $payload ? json_decode($payload,true,64,JSON_THROW_ON_ERROR) : null;
	}

	/** Выпуск не имеет доступа к черновикам и содержимому очереди. */
	public static function publish(Connection $db): array
	{
		return WriteGuard::run($db,static function () use ($db) {
			$snapshot = Snapshot::build(Catalog::load($db));
			$hub = $snapshot['manifest']['hub_uuid'];
			$merges = (new Query())->select(['source_uuid','seq','old_uuid','new_uuid','created_at','author'])
				->from('soft_hub_merges')->where(['source_uuid'=>$hub])->orderBy('seq')->all($db);
			$old = self::latest($db);
			if ($old && $old['snapshot'] === $snapshot && $old['merges'] === $merges) {
				Proposal::published($db,$old);
				return $old;
			}
			$release = ['number'=>($old['number'] ?? 0)+1,'snapshot'=>$snapshot,'merges'=>$merges];
			$release['digest'] = Catalog::hash($release);
			$redirects = self::validate($release,$hub,$old);
			$changes = self::changes($old['snapshot'] ?? null,$snapshot,$redirects);
			self::record($db,$release,$changes);
			Proposal::published($db,$release);
			return $release;
		});
	}

	/** Входящий журнал должен неизменно продолжать префикс. Промежуточные строки не материализуем. */
	public static function validate(array $release, string $hub, ?array $old): array
	{
		if (array_keys($release) !== ['number','snapshot','merges','digest'] || !is_int($release['number'])
			|| $release['number'] < 1 || !is_array($release['merges']) || !array_is_list($release['merges'])
			|| $release['digest'] !== Catalog::hash(array_diff_key($release,['digest'=>1]))) {
			throw new DomainException('Повреждён выпуск.');
		}
		Snapshot::validate($release['snapshot']);
		if ($release['snapshot']['manifest']['hub_uuid'] !== $hub) throw new DomainException('Другой хаб.');
		if ($old && ($release['number'] < $old['number'] || ($release['number'] === $old['number'] && $old !== $release)
			|| array_slice($release['merges'],0,count($old['merges'])) !== $old['merges'])) {
			throw new DomainException('Откат номера или изменение опубликованного журнала.');
		}
		$active = array_fill_keys(array_column($release['snapshot']['soft'],'uuid'), true);
		$next = [];
		foreach ($release['merges'] as $index=>$op) {
			if (!is_array($op) || array_keys($op) !== ['source_uuid','seq','old_uuid','new_uuid','created_at','author']
				|| $op['source_uuid'] !== $hub || $op['seq'] !== $index+1
				|| !is_string($op['author']) || trim($op['author'])==='' || !is_string($op['created_at'])
				|| !preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D',$op['created_at'])) {
				throw new DomainException('Неверная операция или пропуск в журнале.');
			}
			Identity::check($op['old_uuid']);
			Identity::check($op['new_uuid']);
			$from = $op['old_uuid'];
			$to = $op['new_uuid'];
			if ($from === $to || isset($next[$from]) || isset($active[$from]) || isset($next[$to])) {
				throw new DomainException("Конфликт слияния №{$op['seq']}.");
			}
			$next[$from] = $to;
		}
		foreach (array_reverse($next,true) as $from=>$to) {
			$next[$from] = $next[$to] ?? $to;
			if (!isset($active[$next[$from]])) throw new DomainException("Отсутствует конечная карточка $from.");
		}
		return $next;
	}

	/** Вычисляет журнал полей, блокирует удаления без явной миграции. Сами значения есть в двух снимках. */
	public static function changes(?array $before, array $after, array $map): array
	{
		$result = [];
		foreach (Identity::IDS as $table=>$_) {
			$rows = array_column($after[$table],null,'uuid');
			foreach ($before[$table] ?? [] as $row) {
				$id = $row['uuid'];
				if (!isset($rows[$id])) {
					if ($table !== 'soft' || !isset($map[$id])) throw new DomainException("Снятие $table $id требует плана миграции.");
					$result[$table][$id] = ['merged_into'=>$map[$id]];
				} else {
					$fields = [];
					foreach ($row as $key=>$value) if ($value !== $rows[$id][$key]) $fields[] = $key;
					if ($fields) $result[$table][$id] = $fields;
					unset($rows[$id]);
				}
			}
			foreach ($rows as $id=>$_row) $result[$table][$id] = ['created'];
		}
		foreach (['manufacturers_dict','soft_components'] as $table) {
			$remaining = [];
			foreach ($after[$table] as $entry) $remaining[Catalog::hash($entry)] = $entry;
			$seen = [];
			foreach ($before[$table] ?? [] as $entry) {
				if ($table === 'soft_components') {
					foreach ($entry as $key=>$id) $entry[$key] = $map[$id] ?? $id;
				}
				$key = Catalog::hash($entry);
				if (isset($seen[$key])) continue;
				if (!isset($remaining[$key])) throw new DomainException("Снятие связи $table требует плана миграции.");
				unset($remaining[$key]);
				$seen[$key] = true;
			}
			if ($remaining) $result[$table] = array_values($remaining);
		}
		return $result;
	}

	/** Вызывается только после всей проверки и постановки пересканирования. */
	public static function record(Connection $db, array $release, array $changes, ?array $checks = null): void
	{
		$manifest = $release['snapshot']['manifest'];
		$encode = static fn($value)=>json_encode($value,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
		$db->createCommand()->insert('soft_hub_releases',[
			'number'=>$release['number'],'hub_uuid'=>$manifest['hub_uuid'],'revision'=>$manifest['revision'],
			'merge_seq'=>count($release['merges']),'created_at'=>gmdate('Y-m-d H:i:s'),
			'payload'=>$encode($release),'changes'=>$encode($changes),
			'checks'=>$checks === null ? null : $encode($checks),
			'verified_at'=>empty($checks['expected']) ? gmdate('Y-m-d H:i:s') : null,
		])->execute();
	}
}
