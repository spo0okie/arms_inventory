<?php

namespace app\components\softHub;

use app\models\Soft;
use DomainException;
use RuntimeException;
use yii\db\Connection;
use yii\db\Query;

/** Одно решение оператора по направленной паре, включая доказательство просмотренного состояния. */
final class Merge
{
	public const FIELDS = [...Snapshot::FIELDS['soft'], 'notepad', 'manufacturers_id', 'scans_id'];

	/** Все операции относятся только к текущей инсталляции. */
	public function __construct(private Connection $db) {}

	/** Просмотр не создаёт UUID и не регистрирует решения. */
	public function preview(int $id, int $target, array $fields = []): array
	{
		$catalog = Catalog::load($this->db);
		$installation = $catalog['installation'] ?? throw new DomainException('Сначала инициализируйте инсталляцию.');
		$own = $installation['uuid'];
		$hub = $installation['hub_uuid'];
		$inventory = Inventory::inspect($this->db, $catalog);
		$cards = $links = [];
		foreach ([$id,$target] as $pk) {
			$row = $catalog['soft'][$pk] ?? throw new DomainException("Нет ПО #$pk.");
			if (!$row['uuid'] || !in_array($row['owner_uuid'], [$own,$hub], true)) {
				throw new DomainException("Не проверен владелец ПО #$pk.");
			}
			$row['manufacturer'] = $catalog['manufacturers'][$row['manufacturers_id']]['name']
				?? throw new DomainException("Нет производителя ПО #$pk.");
			$cards[$pk] = $row;
			$links[$pk] = $inventory['links']['soft'][$pk] ?? [];
		}
		$key = Candidates::key($cards[$id], $cards[$target]);
		$decision = (new Query())->from('soft_hub_pairs')->where($key)->one($this->db) ?: null;
		$mode = match (true) {
			$cards[$id]['owner_uuid'] === $own => $cards[$target]['owner_uuid'] === $own ? 'edit' : 'attach',
			$cards[$target]['owner_uuid'] === $own => 'reverse',
			default => 'propose',
		};
		if ($mode !== 'edit' && $fields) throw new DomainException('Изменение содержимого эталона на клиенте запрещено.');
		$resolved = self::resolve($cards[$target], $cards[$id], $fields);
		$issues = $inventory['issues'];
		if ((new Query())->from('soft_hub_imports')->where(['accepted_at'=>null])->exists($this->db)) {
			$issues[] = ['reason'=>'Не завершена приёмка импорта.'];
		}
		if ($mode === 'attach') {
			// Решение о локальных пометках и основной картинке не следует из совпадения продуктов.
			foreach (['notepad','scans_id'] as $field) {
				if (trim((string)$cards[$id][$field]) !== '' && $cards[$id][$field] !== $cards[$target][$field]) {
					$issues[] = ['reason'=>"Перед переносом разберите локальное поле $field карточки #$id."];
				}
			}
			// Новая связь двух эталонных карточек создала бы локальное расхождение при следующем pull.
			foreach (['parents','components'] as $side) {
				foreach (array_diff($links[$id][$side] ?? [], $links[$target][$side] ?? []) as $other) {
					if ($catalog['soft'][$other]['owner_uuid'] === $hub) {
						$issues[] = ['reason'=>'Связь компонентов отсутствует в эталоне.', 'id'=>$other];
					}
				}
			}
		}
		if ($mode === 'edit' || $mode === 'attach') {
			$edges = [];
			foreach ($catalog['soft_components'] as $row) {
				$parent = $row['parent_id'] === $id ? $target : $row['parent_id'];
				$child = $row['component_id'] === $id ? $target : $row['component_id'];
				$edges[$parent.'/'.$child] = [$parent,$child];
			}
			try {
				Snapshot::checkGraph($edges);
			} catch (DomainException $error) {
				$issues[] = ['reason'=>$error->getMessage()];
			}
			foreach (['soft_hits','soft_tag_decisions'] as $table) {
				$keys = [];
				foreach ([$id,$target] as $pk) {
					foreach ($links[$pk][$table] ?? [] as $link) {
						$signature = Catalog::hash([$link['target'],$link['version'],$link['tag_id'] ?? null]);
						if (isset($keys[$signature])) {
							$issues[] = ['reason'=>"Конфликт версий или решений в $table.", 'id'=>$link['id']];
						}
						$keys[$signature] = true;
					}
				}
			}
		}
		$compIds = self::affected($cards, $links, $resolved);
		$view = compact('id','target','installation','mode','key','cards','links','decision','resolved','issues','compIds');
		return $view + ['hash'=>Catalog::hash([$view, $catalog, $inventory['hashes'], $inventory['engines']])];
	}

	private static function resolve(array $target, array $source, array $fields): array
	{
		$resolved = array_intersect_key($target, array_flip(self::FIELDS));
		if (array_diff_key($fields, $resolved)) throw new DomainException('Неизвестное поле слияния.');
		foreach ($fields as $field=>$value) {
			if (in_array($field, ['scans_id','manufacturers_id'], true)) {
				if ($field === 'scans_id' && ($value === null || $value === '')) {
					$resolved[$field] = null;
					continue;
				}
				if ((!is_string($value) && !is_int($value)) || !ctype_digit((string)$value)
					|| !in_array((int)$value, [$target[$field],$source[$field]], true)) {
					throw new DomainException("Выберите значение $field из двух карточек.");
				}
				$resolved[$field] = (int)$value;
			} else {
				if (!is_string($value) && $value !== null) throw new DomainException("Неверный формат $field.");
				if ($value === '' && $target[$field] === null) $value = null;
				if (is_string($value)) {
					$value = str_replace("\r\n", "\n", $value);
					if ($value === str_replace("\r\n", "\n", (string)$target[$field])) $value = $target[$field];
				}
				$resolved[$field] = $value;
			}
		}
		if (!trim((string)$resolved['descr'])) throw new DomainException('Укажите название.');
		foreach (['items','additional'] as $field) {
			if ($resolved[$field] === $target[$field]) continue;
			foreach (explode("\n", (string)$resolved[$field]) as $mask) {
				$mask = trim($mask);
				if ($mask !== '' && @preg_match('/'.$mask.'/ui', '') === false) {
					throw new DomainException("Некорректная маска $field.");
				}
			}
		}
		return $resolved;
	}

	private static function affected(array $cards, array $links, array $resolved): array
	{
		$ids = [];
		foreach ($cards as $pk=>$card) {
			$masks = array_map('trim', explode("\n", $card['items']."\n".$resolved['items']));
			$ids += array_fill_keys(Soft::installationCandidates($pk, $masks), true);
			foreach (['soft_in_comps','comps_rescan_queue','soft_tag_decisions'] as $table) {
				foreach ($links[$pk][$table] ?? [] as $link) $ids[$link['target']] = true;
			}
		}
		ksort($ids, SORT_NUMERIC);
		return array_keys($ids);
	}

	/** Хеш относится к показанным полям, направлению, обеим карточкам и связям. */
	public function decide(int $id, int $target, array $fields, string $hash, string $decision, string $reason, string $author): void
	{
		WriteGuard::run($this->db, function (WriteGuard $guard) use ($id,$target,$fields,$hash,$decision,$reason,$author) {
			$view = $this->preview($id, $target, $fields);
			if (!hash_equals($view['hash'], $hash)) {
				throw new DomainException('Изменились поля или связи. Повторите предпросмотр.');
			}
			if (trim($author) === '' || trim($reason) === '') throw new DomainException('Укажите автора и причину.');
			if (($view['decision']['state'] ?? null) === 'different') {
				throw new DomainException('Эта пара отмечена как разные продукты.');
			}
			foreach (Catalog::engines($this->db, ['soft_hub_pairs','soft_hub_merges']) as $engine) {
				if ($engine !== 'InnoDB') throw new DomainException('Журнал должен поддерживать откат.');
			}
			$registry = new Candidates($this->db);
			if ($decision === 'different') {
				$registry->record($view['key'], 'different', $reason, $author);
				return;
			}
			if ($decision !== 'merge' || !in_array($view['mode'], ['edit','attach'], true)) {
				throw new DomainException('Недопустимое направление слияния.');
			}
			if ($view['issues']) throw new DomainException('Перед слиянием устраните конфликты.');
			$this->apply($guard, $view, $reason, $author);
			$registry->record($view['key'], 'merged', $reason, $author);
		});
	}

	private function apply(WriteGuard $guard, array $view, string $reason, string $author): void
	{
		$id = $view['id'];
		$target = $view['target'];
		$source = $view['cards'][$id];
		$destination = $view['cards'][$target];
		$map = [$id=>$target];
		$before = Acceptance::recognize($this->db, $view['compIds']);
		// В отличие от автоматического импорта оператор уже выбрал главный скан.
		// Оба файла остаются, а локальный указатель клиента не подменяет указатель эталона.
		if ($source['scans_id'] !== null) {
			$this->db->createCommand()->update('soft', ['scans_id'=>null], ['id'=>$id])->execute();
		}
		$guard->transfer($map);
		if ($this->db->createCommand()->delete('soft_hub_bindings', ['uuid'=>$source['uuid'],'soft_id'=>$id])->execute() !== 1
			|| $this->db->createCommand()->delete('soft', ['id'=>$id])->execute() !== 1) {
			throw new RuntimeException('Источник слияния изменился.');
		}
		if ($view['mode'] === 'edit') {
			$model = Soft::findOne($target);
			$model->setAttributes($view['resolved'], false);
			$changes = $model->getDirtyAttributes(self::FIELDS);
			if ($changes) {
				if (!$model->validate(array_keys($changes))) throw new DomainException(implode(' ', $model->getFirstErrors()));
				$changes['updated_by'] = mb_substr($author, 0, 32);
				$this->db->createCommand()->update('soft', $changes, ['id'=>$target])->execute();
			}
		}
		$actual = (new Query())->select(self::FIELDS)->from('soft')->where(['id'=>$target])->one($this->db);
		foreach ($view['resolved'] as $field=>$value) {
			if ($actual[$field] !== $value) throw new RuntimeException("Расхождение результата по полю $field.");
		}
		Soft::resetRecognitionCache();
		Acceptance::preserved($before, Acceptance::recognize($this->db, $view['compIds']), $map);
		$guard->enqueue($view['compIds']);
		$owner = $view['installation']['uuid'];
		$seq = (int)(new Query())->from('soft_hub_merges')->where(['source_uuid'=>$owner])->max('seq', $this->db) + 1;
		$this->db->createCommand()->insert('soft_hub_merges', [
			'source_uuid'=>$owner, 'seq'=>$seq, 'old_uuid'=>$source['uuid'], 'new_uuid'=>$destination['uuid'],
			'author'=>$author, 'created_at'=>gmdate('Y-m-d H:i:s'),
			'local_data'=>json_encode(['reason'=>$reason, 'preview'=>$view], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
		])->execute();
		if ($owner === $view['installation']['hub_uuid']) {
			Proposal::merged($this->db,$source['uuid'],$destination['uuid'],$author);
		}
	}
}
