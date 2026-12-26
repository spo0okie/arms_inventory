<?php

namespace app\components\softHub;

use DomainException;
use yii\db\Connection;

/** Один и тот же расчёт для CLI и повторной проверки под блокировкой. */
final class Planner
{
	private array $issues = [];
	private array $targets = [];
	private array $result = [];

	/** Читает всё в переданной транзакции. Не вызывает ActiveRecord, syncSingle или генератор UUID. */
	public function build(Connection $db, array $snapshot, array $decisions = [], array $redirects = []): array
	{
		$release = [];
		if (isset($snapshot['snapshot'])) {
			Publication::validate($snapshot,$snapshot['snapshot']['manifest']['hub_uuid'] ?? '',null);
			$release['release'] = $snapshot;
			$snapshot = $snapshot['snapshot'];
		}
		Snapshot::validate($snapshot);
		$catalog = Catalog::load($db);
		$inventory = Inventory::inspect($db, $catalog);
		$this->targets = $this->result = [];
		$this->issues = $inventory['issues'];
		$hub = $snapshot['manifest']['hub_uuid'];
		$installation = $catalog['installation'];
		if ($installation && (($installation['hub_uuid'] !== null && $installation['hub_uuid'] !== $hub) || $installation['uuid'] === $hub)) {
			$this->issues[] = ['reason'=>'wrong_hub'];
		}
		if (array_diff(array_keys($decisions), ['manufacturers','soft'])) {
			throw new DomainException('Неизвестный раздел ручных решений.');
		}
		$remoteVendors = array_column($snapshot['manufacturers'], 'name', 'uuid');
		$localVendors = array_column($catalog['manufacturers'], 'name', 'id');
		foreach (Identity::IDS as $table=>$_) {
			$choices = $decisions[$table] ?? [];
			if (!is_array($choices) || array_diff_key($choices, $catalog[$table])) {
				throw new DomainException("Нет исходной строки решения $table.");
			}
			$this->match($table, $catalog[$table], $snapshot[$table], $localVendors, $remoteVendors,
				$inventory['links'][$table] ?? [], $choices, $hub, $installation['uuid'] ?? null,
				$table === 'soft' ? $redirects : []);
		}
		$this->dictionary($catalog, $snapshot);
		$this->components($catalog, $snapshot);
		return $release + [
			'revision'=>$snapshot['manifest']['revision'], 'installation'=>$installation,
			'local_sha256'=>Catalog::hash([$catalog, $inventory['hashes'], $inventory['engines']]),
			'engines'=>$inventory['engines'], 'issues'=>$this->issues, 'decisions'=>$decisions,
			'actions'=>$this->result, 'snapshot'=>$snapshot,
		];
	}

	private static function name(string $table, array $row, array $vendors, string $key): string
	{
		if ($table === 'manufacturers') return (string)$row['name'];
		return ($vendors[$row[$key]] ?? '').' '.$row['descr'];
	}

	private function match(string $table, array $local, array $remote, array $localVendors,
		array $remoteVendors, array $links, array $choices, string $hub, ?string $own, array $redirects): void
	{
		$byName = $incoming = $reserved = $claimed = $moves = $names = [];
		$rows = array_column($remote, null, 'uuid');
		foreach ($rows as $uuid=>$row) {
			$name = self::name($table, $row, $remoteVendors, 'manufacturer_uuid');
			$incoming[mb_strtolower($name)][] = $uuid;
		}
		foreach ($local as $id=>$row) {
			$names[$id] = self::name($table, $row, $localVendors, 'manufacturers_id');
			$byName[mb_strtolower($names[$id])][] = $id;
			if ($row['uuid'] !== null) $reserved[$row['uuid']] = $id;
		}
		$actions = [];
		foreach ($local as $id=>$row) {
			$key = mb_strtolower($names[$id]);
			$candidates = $incoming[$key] ?? [];
			$choice = $choices[$id] ?? null;
			$uuid = $row['uuid'];
			$target = null;
			$action = 'blocked';
			$reason = 'unmatched';
			if ($uuid !== null && $row['owner_uuid'] === $hub && isset($rows[$uuid])) {
				$target = $uuid;
				$action = 'keep';
				$reason = 'uuid';
				if ($choice !== null && $choice !== $uuid) $action = 'blocked';
			} elseif ($uuid !== null && $row['owner_uuid'] === $hub && isset($redirects[$uuid],$rows[$redirects[$uuid]])) {
				$target = $redirects[$uuid];
				$moves[$target][] = $id;
				$action = 'move';
				$reason = 'published_merge';
				if (trim((string)$row['notepad']) !== '' || $row['archived']) {
					$action = 'blocked';
					$reason = 'local_metadata';
				}
			} elseif ($uuid !== null && $row['owner_uuid'] !== $own) {
				$reason = 'missing_or_foreign_uuid';
			} elseif ($choice === 'local' || ($uuid !== null && !$candidates && $choice === null)) {
				$action = 'local';
				$reason = 'local_exception';
			} elseif ($table === 'soft' && $uuid === null && is_array($choice)
				&& array_keys($choice) === ['move_to'] && is_string($choice['move_to']) && isset($rows[$choice['move_to']])) {
				$target = $choice['move_to'];
				$action = 'move';
				$reason = 'manual_transfer';
				$moves[$target][] = $id;
				if (trim((string)$row['notepad']) !== '' || $row['archived']) {
					$action = 'blocked';
					$reason = 'local_metadata';
				}
			} elseif (is_string($choice) && isset($rows[$choice]) && $uuid === null) {
				$target = $choice;
				$action = 'bind';
				$reason = 'manual';
			} elseif ($choice !== null || $uuid !== null) {
				$reason = $uuid !== null ? 'local_uuid_collision' : 'invalid_choice';
			} elseif (count($candidates) === 1 && count($byName[$key]) === 1 && !isset($reserved[$candidates[0]])) {
				$target = $candidates[0];
				$action = 'bind';
				$reason = 'legacy_key';
			} elseif ($candidates) {
				$reason = 'ambiguous';
			}
			$changes = [];
			if ($target !== null) {
				if (!in_array($reason,['manual_transfer','published_merge','local_metadata'],true)) $claimed[$target][] = $id;
				foreach (Snapshot::FIELDS[$table] as $field) {
					// Soft::beforeSave собирает пустые списки масок в пустую строку даже при записи местной заметки.
					if (in_array($field,['items','additional'],true) && (string)$row[$field] === (string)$rows[$target][$field]) continue;
					if ($row[$field] !== $rows[$target][$field]) $changes[] = $field;
				}
				if ($table === 'manufacturers' && $changes && !empty($links[$id]['tech_models'])) {
					$action = 'blocked';
					$reason = 'hardware_vendor_change';
				}
				if ($table === 'soft' && ($this->targets['manufacturers'][$row['manufacturers_id']] ?? null)
					!== $rows[$target]['manufacturer_uuid']) {
					$changes[] = 'manufacturers_id';
					if ($reason === 'legacy_key') {
						$action = 'blocked';
						$reason = 'different_vendor';
					}
				}
			}
			$actions[$id] = [
				'id'=>$id, 'name'=>$names[$id], 'uuid'=>$uuid, 'owner_uuid'=>$row['owner_uuid'],
				'action'=>$action, 'reason'=>$reason, 'target_uuid'=>$target,
				'candidates'=>$candidates, 'changes'=>$changes, 'links'=>$links[$id] ?? [],
			];
		}
		foreach ($actions as $id=>&$entry) {
			$target = $entry['target_uuid'];
			if ($target && (count($claimed[$target] ?? []) > 1 || (!$redirects && count($moves[$target] ?? []) > 1))) {
				$entry['action'] = 'blocked';
				$entry['reason'] = 'merge_required';
			}
			if ($entry['action'] === 'blocked') {
				$this->issues[] = ['table'=>$table, 'id'=>$id, 'reason'=>$entry['reason']];
			} elseif ($target) {
				$this->targets[$table][$id] = $target;
			}
		}
		unset($entry);
		$this->result[$table] = $actions;
		$this->result['new'][$table] = [];
		foreach ($incoming as $key=>$uuids) {
			foreach ($uuids as $uuid) {
				if (isset($claimed[$uuid])) continue;
				$blocked = count($uuids) > 1 || array_diff($byName[$key] ?? [], $moves[$uuid] ?? []) !== [];
				if ($blocked) $this->issues[] = ['table'=>$table, 'uuid'=>$uuid, 'reason'=>'unresolved_target'];
				$this->result['new'][$table][] = ['target_uuid'=>$uuid, 'action'=>$blocked ? 'blocked' : 'create'];
			}
		}
	}

	private function dictionary(array $catalog, array $snapshot): void
	{
		$incoming = [];
		foreach ($snapshot['manufacturers_dict'] as $entry) {
			$incoming[mb_strtolower($entry['word'])] = $entry['manufacturer_uuid'];
		}
		$actions = [];
		foreach ($catalog['manufacturers_dict'] as $id=>$row) {
			$key = mb_strtolower($row['word']);
			$vendor = $this->targets['manufacturers'][$row['manufacturers_id']] ?? null;
			$action = 'local';
			if (isset($incoming[$key])) {
				$action = $vendor === $incoming[$key] ? 'keep' : 'blocked';
				if ($action === 'blocked') $this->issues[] = ['reason'=>'publisher_conflict','id'=>$id];
				unset($incoming[$key]);
			}
			$actions[] = ['id'=>$id,'word'=>$row['word'],'action'=>$action];
		}
		foreach ($incoming as $word=>$vendor) {
			$actions[] = ['word'=>(string)$word,'action'=>'create','manufacturer_uuid'=>$vendor];
		}
		$this->result['manufacturers_dict'] = $actions;
	}

	private function components(array $catalog, array $snapshot): void
	{
		$incoming = [];
		foreach ($snapshot['soft_components'] as $row) {
			$incoming[$row['parent_uuid'].'/'.$row['component_uuid']] = $row;
		}
		$actions = $edges = $seen = [];
		foreach ($catalog['soft_components'] as $id=>$row) {
			$parent = $this->targets['soft'][$row['parent_id']] ?? 'local-'.$row['parent_id'];
			$child = $this->targets['soft'][$row['component_id']] ?? 'local-'.$row['component_id'];
			$key = $parent.'/'.$child;
			if (isset($seen[$key])) {
				$actions[] = $row + ['action'=>'deduplicate'];
				continue;
			}
			$seen[$key] = true;
			$edges[] = [$parent,$child];
			$action = isset($incoming[$key]) ? 'keep' : 'local';
			if ($action === 'local' && !str_starts_with($parent,'local-') && !str_starts_with($child,'local-')) {
				$action = 'blocked';
				$this->issues[] = ['reason'=>'component_not_in_snapshot','id'=>$id];
			}
			$actions[] = $row + ['action'=>$action];
			unset($incoming[$key]);
		}
		foreach ($incoming as $row) {
			$actions[] = $row + ['action'=>'create'];
			$edges[] = [$row['parent_uuid'],$row['component_uuid']];
		}
		try {
			Snapshot::checkGraph($edges);
		} catch (DomainException $error) {
			$this->issues[] = ['reason'=>'component_graph','detail'=>$error->getMessage()];
		}
		$this->result['soft_components'] = $actions;
	}
}
