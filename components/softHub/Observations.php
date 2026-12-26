<?php

namespace app\components\softHub;

use app\models\{ManufacturersDict, Soft, SwList};
use DomainException;
use Yii;
use yii\db\Connection;
use yii\db\Query;

/** Формат наблюдений не зависит от диагностического экспорта soft-raw. */
final class Observations
{
	public const LIMIT = 100;
	public const MAX_BYTES = 1048576;

	/** Фильтр обязателен для сети. Ошибка PCRE не должна разрешить передачу данных. */
	public static function masks(string $file): array
	{
		if (!$file || str_contains($file, '://') || !is_file($file) || !is_readable($file)) {
			throw new DomainException('Нужен локальный файл soft.export_filter.');
		}
		$masks = [];
		$lines = file($file, FILE_IGNORE_NEW_LINES);
		if ($lines === false) throw new DomainException('Ошибка чтения soft.export_filter.');
		foreach ($lines as $number=>$line) {
			if (!$number && str_starts_with($line, "\xEF\xBB\xBF")) $line = substr($line, 3);
			$mask = trim($line);
			if ($mask === '' || $mask[0] === '#') continue;
			self::matches($mask, '');
			$masks[] = $mask;
		}
		if (!$masks) throw new DomainException('Нет действующих масок soft.export_filter.');
		return $masks;
	}

	private static function matches(string $mask, string $value): bool
	{
		// Тот же формат, что у SoftHits::compare, с явной проверкой ошибки regexp.
		$result = @preg_match('/'.$mask.'/ui', $value);
		if ($result === false) throw new DomainException('Ошибка выражения soft.export_filter.');
		return $result === 1;
	}

	/** Проверяется и перед повтором сохранённой пачки, если маски ужесточились. */
	public static function filtered(array $row, array $masks): bool
	{
		foreach ($masks as $mask) {
			foreach (['name','publisher','version'] as $field) {
				if (($row[$field] ?? '') !== '' && self::matches($mask, $row[$field])) return true;
			}
		}
		return false;
	}

	/** Ключ включает исходную строку версии. Нет версии и строка «0» различаются. */
	public static function key(array $row): string
	{
		return Catalog::hash([$row['name'], $row['publisher'], $row['version']]);
	}

	/** Читает только raw_soft. Количество — число ОС с данным ключом, включая архивные. */
	public static function unknown(iterable $rawRows, array $masks): array
	{
		$rows = [];
		foreach ($rawRows as $raw) {
			$list = new SwList();
			if (!$list->loadRaw($raw)) continue;
			$seen = [];
			foreach ($list->data as $card) {
				if (!is_string($card['name'] ?? null) || trim($card['name']) === '') continue;
				$version = $card['version'] ?? null;
				$row = [
					'name'=>$card['name'],
					'publisher'=>$card['publisher'] ?? '',
					'version'=>is_string($version) && trim($version) === '' ? null : $version,
					'count'=>1,
				];
				if (!self::valid($row) || self::filtered($row, $masks)) continue;
				$key = self::key($row);
				if (isset($seen[$key])) continue;
				$seen[$key] = true;
				if (isset($rows[$key])) $rows[$key]['count']++;
				else $rows[$key] = $row;
			}
		}
		ksort($rows);
		return $rows;
	}

	/** Проверяем отдельно: строки разных источников не могут совместно дать совпадение. */
	public static function known(array $row): bool
	{
		$list = new SwList();
		$raw = json_encode([
			'name'=>$row['name'], 'publisher'=>$row['publisher'], 'version'=>$row['version'],
		], JSON_THROW_ON_ERROR);
		return $list->loadRaw($raw) && !$list->data;
	}

	private static function valid(mixed $row): bool
	{
		if (!is_array($row) || count($row) !== 4 || !is_int($row['count'] ?? null)
			|| $row['count'] < 1 || $row['count'] > 2147483647) return false;
		foreach (['name','publisher','version'] as $field) {
			if (!array_key_exists($field, $row)) return false;
			$value = $row[$field];
			if ($field === 'version' && $value === null) continue;
			if (!is_string($value) || mb_strlen($value) > 512 || preg_match('/[\x00-\x1f\x7f]/', $value)) return false;
			if ($field !== 'publisher' && trim($value) === '') return false;
		}
		return true;
	}

	/** Строгий белый список полей. Клиент не может указать источник или готовую карточку. */
	public static function validate(array $batch): void
	{
		$rows = $batch['observations'] ?? null;
		if (count($batch) !== 2 || !is_int($batch['id'] ?? null) || $batch['id'] < 1
			|| !is_array($rows) || !array_is_list($rows) || !$rows || count($rows) > self::LIMIT
			|| strlen(json_encode($batch, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > self::MAX_BYTES) {
			throw new DomainException('Неверный формат или размер пачки.');
		}
		$seen = [];
		foreach ($rows as $row) {
			if (!self::valid($row) || isset($seen[self::key($row)])) {
				throw new DomainException('Неверное или повторное наблюдение.');
			}
			$seen[self::key($row)] = true;
		}
	}

	/** Источник передаёт слой авторизации. Заголовок пачки и все значения фиксируются совместно. */
	public static function receive(Connection $db, string $sourceUuid, array $batch): array
	{
		if ($db !== Yii::$app->db) throw new DomainException('Нужна текущая БД распознавателя.');
		Identity::check($sourceUuid);
		self::validate($batch);
		return $db->transaction(static function () use ($db, $sourceUuid, $batch) {
			// Номер важен только в пределах одного источника. Сериализуем проверку и запись.
			$hub = $db->createCommand('SELECT * FROM soft_hub_installations WHERE id=1 FOR UPDATE')->queryOne();
			if (!$hub || $hub['uuid'] !== $hub['hub_uuid'] || $sourceUuid === $hub['uuid']) {
				throw new DomainException('Приём доступен на хабе от внешнего источника.');
			}
			$id = ['source_uuid'=>$sourceUuid, 'batch_id'=>$batch['id']];
			$digest = Catalog::hash($batch);
			$ack = ['id'=>$batch['id'], 'digest'=>$digest, 'source_uuid'=>$sourceUuid, 'hub_uuid'=>$hub['uuid']];
			$old = (new Query())->select('digest')->from('soft_hub_batches')->where($id)->scalar($db);
			if ($old === $digest) return $ack;
			if ($old !== false) throw new DomainException('Номер пачки уже занят другим содержимым.');

			Soft::resetRecognitionCache();
			ManufacturersDict::resetCache();
			$now = gmdate('Y-m-d H:i:s');
			$db->createCommand()->insert('soft_hub_batches', $id + [
				'digest'=>$digest, 'received_at'=>$now,
			])->execute();
			$previous = (new Query())->select(['batch_id','fingerprint'])->from('soft_hub_observations')
				->where(['source_uuid'=>$sourceUuid, 'fingerprint'=>array_map([self::class,'key'], $batch['observations'])])
				->indexBy('fingerprint')->column($db);
			foreach ($batch['observations'] as $row) {
				$key = self::key($row);
				if (($previous[$key] ?? 0) >= $batch['id']) continue;
				$db->createCommand()->upsert('soft_hub_observations', $id + $row + [
					'fingerprint'=>$key, 'known'=>(int)self::known($row), 'updated_at'=>$now,
				])->execute();
			}
			return $ack;
		});
	}
}
