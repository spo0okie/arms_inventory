<?php

namespace app\components\softHub;

use DomainException;

/** На проводе только белый список определений. Числовые ключи остаются в БД. */
final class Snapshot
{
	public const FIELDS = [
		'manufacturers'=>['name','full_name','comment'],
		'soft'=>['descr','comment','items','additional','links'],
	];
	private const SECTIONS = ['manufacturers','soft','manufacturers_dict','soft_components'];

	/** Упаковывает один срез. Ревизия адресует содержимое и владельца, без даты запуска. */
	public static function build(array $catalog): array
	{
		$installation = $catalog['installation'];
		if (!$installation || $installation['uuid'] !== $installation['hub_uuid']) {
			throw new DomainException('Снимок выпускает только инициализированный хаб.');
		}
		$sections = array_fill_keys(self::SECTIONS, []);
		foreach (self::FIELDS as $table=>$fields) {
			foreach ($catalog[$table] as $id=>$row) {
				if (!$row['uuid'] || $row['owner_uuid'] !== $installation['uuid']) {
					throw new DomainException("Нет привязки хаба для $table #$id.");
				}
				$item = ['uuid'=>$row['uuid'], 'owner_uuid'=>$row['owner_uuid']];
				if ($table === 'soft') $item['manufacturer_uuid'] = self::uuid($catalog['manufacturers'], $row['manufacturers_id']);
				foreach ($fields as $field) $item[$field] = $row[$field];
				$sections[$table][] = $item;
			}
		}
		foreach ($catalog['manufacturers_dict'] as $row) {
			$sections['manufacturers_dict'][] = [
				'word'=>$row['word'], 'manufacturer_uuid'=>self::uuid($catalog['manufacturers'], $row['manufacturers_id']),
			];
		}
		foreach ($catalog['soft_components'] as $row) {
			$sections['soft_components'][] = [
				'parent_uuid'=>self::uuid($catalog['soft'], $row['parent_id']),
				'component_uuid'=>self::uuid($catalog['soft'], $row['component_id']),
			];
		}
		foreach ($sections as &$items) sort($items, SORT_REGULAR);
		unset($items);
		$doc = ['manifest'=>self::manifest($installation['uuid'], $sections)] + $sections;
		self::validate($doc);
		return $doc;
	}

	private static function uuid(array $rows, mixed $id): string
	{
		return $rows[$id]['uuid'] ?? throw new DomainException('Ссылка без UUID в каталоге хаба.');
	}

	private static function manifest(string $hub, array $sections): array
	{
		$manifest = ['hub_uuid'=>$hub];
		foreach (self::SECTIONS as $key) {
			$manifest['sections'][$key] = ['count'=>count($sections[$key]), 'sha256'=>Catalog::hash($sections[$key])];
		}
		return $manifest + ['revision'=>Catalog::hash($manifest)];
	}

	private static function keys(mixed $row, array $keys): void
	{
		if (!is_array($row) || count($row) !== count($keys) || array_diff($keys, array_keys($row))) {
			throw new DomainException('Неожиданный набор полей снимка.');
		}
	}

	/** Проверка на границе доверия до сопоставления, включая связи, владельца и уникальность. */
	public static function validate(array $doc): void
	{
		self::keys($doc, ['manifest', ...self::SECTIONS]);
		$hub = $doc['manifest']['hub_uuid'] ?? null;
		Identity::check($hub);
		foreach (self::SECTIONS as $key) {
			if (!is_array($doc[$key]) || !array_is_list($doc[$key])) throw new DomainException("Ожидался массив $key.");
		}
		if ($doc['manifest'] !== self::manifest($hub, $doc) || !$doc['soft']) {
			throw new DomainException('Пустой каталог либо нарушена целостность снимка.');
		}
		$types = [];
		foreach (self::FIELDS as $table=>$fields) {
			$keys = ['uuid','owner_uuid', ...$fields];
			if ($table === 'soft') $keys[] = 'manufacturer_uuid';
			foreach ($doc[$table] as $row) {
				self::keys($row, $keys);
				Identity::check($row['uuid']);
				if ($row['owner_uuid'] !== $hub || isset($types[$row['uuid']])) {
					throw new DomainException('Чужой владелец или повтор UUID.');
				}
				$types[$row['uuid']] = $table;
				foreach ($fields as $field) {
					if ($row[$field] !== null && !is_string($row[$field])) throw new DomainException("Неверное поле $field.");
				}
				if (trim((string)$row[$fields[0]]) === '') throw new DomainException("Пустое имя $table.");
				if ($table === 'soft') self::reference($types, $row['manufacturer_uuid'], 'manufacturers');
			}
		}
		$words = [];
		foreach ($doc['manufacturers_dict'] as $row) {
			self::keys($row, ['word','manufacturer_uuid']);
			self::reference($types, $row['manufacturer_uuid'], 'manufacturers');
			if (!is_string($row['word']) || !trim($row['word']) || isset($words[mb_strtolower($row['word'])])) {
				throw new DomainException('Пустой или неоднозначный издатель.');
			}
			$words[mb_strtolower($row['word'])] = true;
		}
		$edges = [];
		foreach ($doc['soft_components'] as $row) {
			self::keys($row, ['parent_uuid','component_uuid']);
			foreach ($row as $uuid) self::reference($types, $uuid, 'soft');
			$edges[] = [$row['parent_uuid'], $row['component_uuid']];
		}
		self::checkGraph($edges);
	}

	private static function reference(array $types, mixed $uuid, string $table): void
	{
		Identity::check($uuid);
		if (($types[$uuid] ?? null) !== $table) throw new DomainException("Неизвестная ссылка на $table.");
	}

	/** Проверяет весь граф, в том числе циклы длиной больше двух. */
	public static function checkGraph(array $edges): void
	{
		$children = $degree = [];
		foreach ($edges as [$parent, $child]) {
			if (isset($children[$parent][$child])) throw new DomainException('Дубль связи компонентов.');
			$children[$parent][$child] = true;
			$degree[$parent] ??= 0;
			$degree[$child] = ($degree[$child] ?? 0) + 1;
		}
		$roots = array_keys($degree, 0, true);
		while ($roots) {
			$parent = array_pop($roots);
			unset($degree[$parent]);
			foreach ($children[$parent] ?? [] as $child=>$_) {
				if (--$degree[$child] === 0) $roots[] = $child;
			}
		}
		if ($degree) throw new DomainException('Цикл связей компонентов.');
	}
}
