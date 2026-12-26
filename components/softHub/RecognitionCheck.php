<?php

namespace app\components\softHub;

use app\models\{ManufacturersDict, Soft, SoftHits, SwList};
use DomainException;
use Yii;
use yii\db\{Connection, Query};

/** Сравнивает реальный SwList до и после изменения правил в одной транзакции. */
final class RecognitionCheck
{
	private array $samples = [];
	private array $hosts = [];
	private array $targets = [];

	/** Учитывает и старые, и новые маски. Новое слово словаря также влияет на другие продукты издателя. */
	public static function capture(Connection $db, array $masks, array $targets = [], ?string $newWord = null): self
	{
		if ($db !== Yii::$app->db || !$db->getTransaction()) {
			throw new DomainException('Для проверки нужна текущая транзакция ARMS.');
		}
		self::reset();
		$check = new self();
		$masks = array_values(array_filter(array_map('trim', $masks), 'strlen'));
		foreach ($masks as $mask) {
			if (@preg_match('/'.$mask.'/ui', '') === false) throw new DomainException('Некорректная маска распознавания.');
		}
		foreach ($targets as $target) {
			$raw = self::raw($target);
			$check->targets[$raw] = [$target['name'],$target['publisher']];
			$check->samples[$raw] = self::resolve($raw);
		}
		$matches = static fn($row) => ($newWord !== null && mb_strtolower($row['publisher'] ?? '') === mb_strtolower($newWord))
			|| (is_string($row['name'] ?? null) && SoftHits::SearchHits($masks, [$row['name']]));
		// Сверяем потерю распознаваний на полном отпечатке ОС, включая конкурирующие правила.
		$comps = (new Query())->select(['id','raw_soft'])->from('comps')->where(['not',['raw_soft'=>null]]);
		foreach ($comps->each(25, $db) as $comp) {
			$raw = $comp['raw_soft'];
			foreach (SwList::decodeRaw($raw) ?? [] as $row) {
				if (!$matches($row)) continue;
				$check->hosts[] = $comp['id'];
				$check->samples[$raw] ??= self::resolve($raw);
				break;
			}
		}
		$observed = (new Query())->select(['name','publisher','version'])->distinct()->from('soft_hub_observations');
		foreach ($observed->each(100, $db) as $row) {
			if (!$matches($row)) continue;
			$raw = self::raw($row);
			$check->samples[$raw] ??= self::resolve($raw);
		}
		return $check;
	}

	private static function raw(array $row): string
	{
		return json_encode(['name'=>$row['name'],'publisher'=>$row['publisher'],'version'=>$row['version']],
			JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
	}

	/** Сбросить также после отката, иначе следующий запрос увидит несохранённые правила. */
	public static function reset(): void
	{
		Soft::resetRecognitionCache();
		ManufacturersDict::resetCache();
	}

	private static function resolve(string $raw): array
	{
		$sw = new SwList();
		if (!$sw->loadRaw($raw)) throw new DomainException('Невозможно проверить отпечаток.');
		$recognized = [];
		foreach ($sw->items as $id=>$item) {
			foreach ($item['hit']->hit_items as $hit) $recognized[$id][$hit['string']] = true;
			foreach ($item['packages'] ?? [] as $package) $recognized[$id]["\0".serialize($package)] = true;
		}
		$unknown = [];
		foreach ($sw->data as $index=>$package) $unknown[$index] = [$package['name'],$package['publisher'] ?? ''];
		return [$recognized,$unknown];
	}

	/** Возвращает ОС для рескана. Новые совпадения вне целевого имени допустимы только при явном ревью. */
	public function verify(int $softId, bool $allowNew = false): array
	{
		self::reset();
		$names = array_column($this->targets,0);
		foreach ($this->samples as $raw=>[$before,$unknown]) {
			[$after,$remaining] = self::resolve($raw);
			if (isset($this->targets[$raw]) && array_keys($after) !== [$softId]) {
				throw new DomainException('Целевой отпечаток не распознан однозначно нужным продуктом.');
			}
			if (!$allowNew) {
				foreach (array_diff_key($unknown,$remaining) as $found) {
					if (!in_array($found,$this->targets,true)) {
						throw new DomainException('Правило затронуло продукт другого издателя или с другим названием.');
					}
				}
			}
			foreach ($before as $id=>$hits) {
				if (array_diff_key($hits, $after[$id] ?? [])) {
					throw new DomainException('Нарушено прежнее распознавание или версия ПО #'.$id.'.');
				}
			}
			foreach ($after as $id=>$hits) {
				foreach (array_diff_key($hits, $before[$id] ?? []) as $name=>$_) {
					if ($id === $softId && ($allowNew || in_array((string)$name, $names, true)
						|| str_starts_with((string)$name, "\0"))) continue;
					throw new DomainException('Появилось постороннее совпадение ПО #'.$id.'.');
				}
			}
		}
		return $this->hosts;
	}
}
