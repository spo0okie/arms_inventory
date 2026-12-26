<?php

namespace app\components\softHub;

use app\models\Soft;
use DomainException;
use RuntimeException;
use yii\db\Connection;
use yii\db\Query;

/** Перенос одной проверенной карты старых PK. Вызывает владелец транзакции под mutex. */
final class LinkTransfer
{
	private array $restore = [];
	private array $affected;

	/** Целевые строки уже существуют. Старые выводятся из обращения только после сверки. */
	public function __construct(private Connection $db, private array $map)
	{
		$this->affected = array_values(array_unique([...array_keys($map), ...array_values($map)]));
		if (array_intersect(array_keys($map), $map)) throw new DomainException('Нужна конечная карта без цепочек.');
	}

	/** Переносит ссылки и сверяет точные результирующие строки перед удалением исходных карточек. */
	public function transfer(array $engines, string $recovery): void
	{
		if (!$this->map) return;
		if (!$this->db->getTransaction()) throw new DomainException('Перенос требует транзакции.');
		$this->previews();
		foreach ([
			'soft_in_comps'=>['soft_id','comp_id'],
			'soft_in_lics'=>['soft_id','lics_id'],
			'soft_version_tag_rule_products'=>['soft_id','rule_id'],
			'soft_components'=>['parent_id','component_id'],
			'scans'=>['id'],
			'soft_tag_decisions'=>['soft_id','tag_id','comp_id','version'],
			'soft_hits'=>['soft_id','comp_id','version'],
			'tags_links'=>['model_id','tag_id'],
			'comps_rescan_queue'=>['id'],
			'soft_in_lists'=>['soft_id','list_id'],
		] as $table=>$unique) {
			$fields = match ($table) {
				'soft_components'=>['parent_id','component_id'],
				'tags_links'=>['model_id'],
				default=>['soft_id'],
			};
			$nonTransactional = $engines[$table] !== 'InnoDB';
			if ($nonTransactional && ($table !== 'soft_in_lists' || !in_array($engines[$table], ['MyISAM','Aria'], true))) {
				throw new DomainException("Нет проверенного отката для $table.");
			}
			$this->rewrite($table, $fields, $unique, $nonTransactional ? $recovery : null);
		}
		$edges = (new Query())->select(['parent_id','component_id'])->from('soft_components')->all($this->db);
		Snapshot::checkGraph(array_map('array_values', $edges));
	}

	private function previews(): void
	{
		$rows = (new Query())->select(['id','scans_id'])->from('soft')->where(['id'=>$this->affected])
			->indexBy('id')->all($this->db);
		if (count($rows) !== count($this->affected)) throw new DomainException('Нет участника переноса.');
		foreach ($this->map as $source=>$dest) {
			$preview = $rows[$source]['scans_id'];
			if (!$preview) continue;
			if ($rows[$dest]['scans_id'] && $preview != $rows[$dest]['scans_id']) {
				throw new DomainException("Конфликт основных изображений ПО #$source и #$dest.");
			}
			$this->db->createCommand()->update('soft', ['scans_id'=>$preview], ['id'=>$dest])->execute();
			$rows[$dest]['scans_id'] = $preview;
		}
	}

	private function rows(string $table, array $fields): array
	{
		$query = (new Query())->from($table)->orderBy($table === 'soft_version_tag_rule_products' ? 'rule_id,soft_id' : 'id');
		foreach ($fields as $field) $query->orWhere([$field=>$this->affected]);
		if ($table === 'tags_links') $query->andWhere(['model_class'=>Soft::class]);
		return $query->all($this->db);
	}

	private function rewrite(string $table, array $fields, array $unique, ?string $recovery): void
	{
		$before = $this->rows($table, $fields);
		$expected = $updates = $deletes = [];
		// В случае дубля у приёмника оставляем его PK и метаданные.
		foreach ([false,true] as $moving) {
			foreach ($before as $row) {
				$changes = [];
				foreach ($fields as $field) {
					if (isset($this->map[$row[$field]])) $changes[$field] = $this->map[$row[$field]];
				}
				if ((bool)$changes !== $moving) continue;
				$new = $changes + $row;
				$key = Catalog::hash(array_map(static fn($field)=>$new[$field], $unique));
				$pk = isset($row['id']) ? ['id'=>$row['id']] : $row;
				if (isset($expected[$key])) {
					if (in_array($table, ['soft_hits','soft_tag_decisions'], true)) {
						throw new DomainException("Конфликт версий или решений в $table, требуется ревью.");
					}
					$deletes[] = $pk;
					continue;
				}
				$expected[$key] = $new;
				if ($changes) $updates[] = [$pk,$changes];
			}
		}
		if ($recovery !== null && ($updates || $deletes)) {
			// По месту меняем soft_id либо удаляем дубль. Новых PK в MyISAM не создаём.
			Catalog::save($recovery, ['map'=>$this->map,'soft_in_lists'=>$before,'expected'=>array_values($expected)]);
			$this->restore = $before;
		}
		foreach ($updates as [$pk,$changes]) {
			if ($this->db->createCommand()->update($table, $changes, $pk)->execute() !== 1) {
				throw new RuntimeException("Связь $table уже изменилась.");
			}
		}
		foreach ($deletes as $pk) {
			if ($this->db->createCommand()->delete($table, $pk)->execute() !== 1) {
				throw new RuntimeException("Не подтверждено удаление дубля $table.");
			}
		}
		if ($table === 'tags_links' && $deletes) {
			$this->db->createCommand()->update('tags',[
				'usage_count'=>new \yii\db\Expression('(SELECT COUNT(*) FROM tags_links WHERE tag_id=tags.id)'),
			],['id'=>array_unique(array_column($before,'tag_id'))])->execute();
		}
		$actual = $this->rows($table, $fields);
		$expected = array_values($expected);
		sort($actual);
		sort($expected);
		if ($actual != $expected) throw new RuntimeException("Не совпадают строки $table после переноса.");
	}

	/** Компенсация только известных строк MyISAM после отката InnoDB. */
	public function compensate(): void
	{
		if (!$this->restore) return;
		foreach ($this->restore as $row) {
			$this->db->createCommand()->upsert('soft_in_lists', $row, ['soft_id'=>$row['soft_id']])->execute();
		}
		if ($this->rows('soft_in_lists', ['soft_id']) !== $this->restore) {
			throw new RuntimeException('Не удалось подтвердить восстановление soft_in_lists. Синхронизацию не включать.');
		}
	}
}
