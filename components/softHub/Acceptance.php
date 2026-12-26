<?php

namespace app\components\softHub;

use app\models\{ManufacturersDict, Soft, SwList};
use DomainException;
use yii\db\{Connection, Query};

/** Контроль распознавания версий и неизменности локальных данных при подключении. */
final class Acceptance
{
	/** Пары (продукт, версия) штатного распознавателя без записи и без текста отпечатков в отчёте. */
	public static function recognize(Connection $db, ?array $ids = null): array
	{
		Soft::resetRecognitionCache();
		ManufacturersDict::resetCache();
		$query = (new Query())->select(['id','raw_soft'])->from('comps')->orderBy('id');
		if ($ids === null) $query->where(['or',['<>','raw_soft',''],
			['id'=>(new Query())->select('comp_id')->from('soft_hits')],
			['id'=>(new Query())->select('comps_id')->from('comps_rescan_queue')]]);
		else $query->where(['id'=>$ids]);
		$result = [];
		foreach ($query->each(25, $db) as $row) {
			$list = new SwList();
			$id = $row['id'];
			if (strlen($row['raw_soft'] ?? '') && !$list->loadRaw($row['raw_soft'])) {
				throw new DomainException("Не разобран отпечаток ОС #$id.");
			}
			$result[$id] = [];
			foreach ($list->items as $softId=>$item) {
				if (!$item['found']) continue;
				foreach (array_unique(array_column($item['packages'] ?? [], 'version')) ?: [''] as $version) {
					$result[$id][] = [(int)$softId,(string)$version];
				}
			}
			sort($result[$id]);
		}
		return $result;
	}

	/** Старые распознавания должны сохраниться с учётом замены ID. */
	public static function preserved(array $before, array $after, array $map): void
	{
		foreach ($before as $id=>$versions) {
			foreach ($versions as [$old,$version]) {
				if (!in_array([$map[$old] ?? $old,$version], $after[$id] ?? [], true)) {
					throw new DomainException("Потеря распознавания ПО #$old на ОС #$id.");
				}
			}
		}
	}

	/** Снимок после переноса. При рескане меняются только вычисляемые обнаружения, их теги и очередь. */
	public static function signature(Connection $db): string
	{
		$catalog = Catalog::load($db);
		$inventory = Inventory::inspect($db, $catalog);
		if ($inventory['issues']) throw new DomainException('Ошибки инвентаризации: '.json_encode($inventory['issues']));
		$hashes = $inventory['hashes'];
		unset($hashes['soft_hits'], $hashes['comps_rescan_queue']);
		$hashes['tags_links'] = (new Query())->from('tags_links')->where(['model_class'=>Soft::class])->orderBy('id')->all($db);
		return Catalog::hash([$catalog,$hashes,$inventory['engines']]);
	}

	/** Сверка результата именно после штатного comps/rescan. Любая ошибка оставляет клиента автономным. */
	public static function accept(Connection $db, string $hash): string
	{
		return WriteGuard::run($db, static function () use ($db,$hash) {
			$row = (new Query())->from('soft_hub_imports')->where(['plan_hash'=>$hash])->one($db);
			if (!$row) throw new DomainException('Нет применённого плана.');
			if ($row['accepted_at']) return $row['revision'];
			$checks = json_decode($row['checks'], true, 64, JSON_THROW_ON_ERROR);
			if (self::signature($db) !== $checks['signature']) throw new DomainException('Изменились каталог, отпечатки или связи.');
			self::verifyRescan($db, $checks['expected']);
			if (isset($checks['release'])) Publication::record($db,$checks['release'],['initial'=>true]);
			$db->createCommand()->update('soft_hub_installations', [
				'hub_uuid'=>$checks['snapshot']['manifest']['hub_uuid'], 'revision'=>$row['revision'],
			], ['id'=>1])->execute();
			$db->createCommand()->update('soft_hub_imports', ['accepted_at'=>gmdate('Y-m-d H:i:s')], ['plan_hash'=>$hash])->execute();
			return $row['revision'];
		});
	}

	/** Проверяет точные наборы версий по всем контрольным ОС. */
	public static function verifyRescan(Connection $db, array $expected): void
	{
		$ids = array_keys($expected);
		if ((new Query())->from('comps_rescan_queue')->where(['comps_id'=>$ids])->exists($db)) {
			throw new DomainException('Не завершён comps/rescan.');
		}
		$actual = array_fill_keys($ids, []);
		$query = (new Query())->select(['comp_id','soft_id','version'])->from('soft_hits')->where(['comp_id'=>$ids]);
		foreach ($query->each(500, $db) as $row) $actual[$row['comp_id']][] = [(int)$row['soft_id'],$row['version']];
		foreach ($actual as $id=>$rows) {
			sort($rows);
			if ($rows !== $expected[$id]) throw new DomainException("Не совпадают распознанные версии на ОС #$id.");
		}
	}
}
