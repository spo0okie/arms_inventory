<?php

namespace app\components\softHub;

use app\models\{Soft, SoftHits};
use yii\db\Connection;
use yii\db\Query;

/** Локальная часть отчёта. В сетевой снимок не попадает даже перечень установок. */
final class Inventory
{
	/** Таблица, объект назначения и его поле для проверки ссылочной целостности. */
	public const LINKS = [
		'soft_in_comps'=>['comps','comp_id'],
		'soft_in_lics'=>['lic_groups','lics_id'],
		'soft_in_lists'=>['soft_lists','list_id'],
		'soft_version_tag_rule_products'=>['soft_version_tag_rules','rule_id'],
		'soft_hits'=>['comps','comp_id'],
		'soft_tag_decisions'=>['comps','comp_id'],
		'comps_rescan_queue'=>['comps','comps_id'],
	];

	/** Подпись строк, а не только счётчиков. Не выгружаем отпечатки, ключи лицензий и сканы. */
	public static function inspect(Connection $db, array $catalog): array
	{
		$links = $issues = $hashes = [];
		$tables = array_merge(Catalog::TABLES, array_keys(self::LINKS), array_column(self::LINKS, 0), [
			'scans','tech_models','tags','tags_links','lic_items','lic_keys','soft_hub_imports',
		]);
		$assignments = [];
		foreach (['lic_groups','lic_items','lic_keys'] as $type) {
			foreach (['arms','comps','users'] as $target) {
				$assignments[] = $type.'_in_'.$target;
			}
		}
		$engines = Catalog::engines($db, array_unique([...$tables, ...$assignments]));
		foreach (self::LINKS as $table=>[$target,$field]) {
			$query = (new Query())->select(['l.*','target_id'=>'r.id'])->from(['l'=>$table])
				->leftJoin(['r'=>$target], "l.$field=r.id")
				->orderBy($table === 'soft_version_tag_rule_products' ? 'l.rule_id,l.soft_id' : 'l.id');
			if ($target === 'comps') $query->addSelect(['archived'=>'r.archived']);
			$digest = hash_init('sha256');
			foreach ($query->each(500, $db) as $row) {
				hash_update($digest, Catalog::hash($row));
				$id = $row['soft_id'];
				if ($id === null && $table === 'comps_rescan_queue' && $row['target_id'] !== null) continue;
				if (!isset($catalog['soft'][$id]) || $row['target_id'] === null) {
					$issues[] = ['reason'=>'dangling_link','table'=>$table,'soft_id'=>$id,'target'=>$row[$field]];
				}
				$link = ['target'=>$row[$field]] + array_intersect_key($row, array_flip(['id','version','archived','tag_id']));
				$links['soft'][$id][$table][] = $link;
			}
			$hashes[$table] = hash_final($digest);
		}
		foreach ($catalog['soft_components'] as $edge) {
			[$parent,$child] = [$edge['parent_id'],$edge['component_id']];
			if (!isset($catalog['soft'][$parent], $catalog['soft'][$child])) {
				$issues[] = ['reason'=>'dangling_component','edge'=>$edge];
			}
			$links['soft'][$parent]['components'][] = $child;
			$links['soft'][$child]['parents'][] = $parent;
		}
		foreach (['soft','manufacturers_dict','tech_models'] as $table) {
			$rows = (new Query())->select(['id','manufacturers_id'])->from($table)->orderBy('id')->all($db);
			$hashes[$table] = Catalog::hash($rows);
			foreach ($rows as $row) {
				$vendor = $row['manufacturers_id'];
				if ($vendor === null && $table === 'tech_models') continue;
				if (!isset($catalog['manufacturers'][$vendor])) {
					$issues[] = ['reason'=>'missing_vendor','table'=>$table,'id'=>$row['id']];
				}
				$links['manufacturers'][$vendor][$table][] = $row['id'];
			}
		}
		$scans = (new Query())->select(['id','soft_id'])->from('scans')->orderBy('id')->indexBy('id')->all($db);
		foreach ($scans as $scan) {
			$id = $scan['soft_id'];
			if ($id === null) continue;
			if (!isset($catalog['soft'][$id])) $issues[] = ['reason'=>'orphan_scan','id'=>$scan['id']];
			$links['soft'][$id]['scans'][] = $scan['id'];
		}
		foreach ($catalog['soft'] as $id=>$row) {
			if (($preview = $row['scans_id']) === null) continue;
			$links['soft'][$id]['scans_id'] = $preview;
			if (!isset($scans[$preview]) || ($scans[$preview]['soft_id'] ?? $id) != $id) {
				$issues[] = ['reason'=>'preview_conflict','soft_id'=>$id,'preview'=>$preview];
			}
		}
		$hashes['scans'] = Catalog::hash($scans);
		foreach ([Soft::class=>'soft', SoftHits::class=>'soft_hits'] as $class=>$table) {
			$broken = (new Query())->select('l.id')->from(['l'=>'tags_links'])
				->leftJoin(['m'=>$table],'m.id=l.model_id')->leftJoin(['t'=>'tags'],'t.id=l.tag_id')
				->where(['l.model_class'=>$class])->andWhere(['or',['m.id'=>null],['t.id'=>null]])->orderBy('l.id');
			foreach ($broken->column($db) as $id) $issues[] = ['reason'=>'dangling_tag','table'=>'tags_links','id'=>$id];
		}
		foreach (['soft_tag_decisions','soft_version_tag_rules'] as $table) {
			$broken = (new Query())->select('d.id')->from(['d'=>$table])->leftJoin(['t'=>'tags'],'t.id=d.tag_id')
				->where(['t.id'=>null])->orderBy('d.id');
			foreach ($broken->column($db) as $id) $issues[] = ['reason'=>'dangling_tag','table'=>$table,'id'=>$id];
		}
		// Включаем назначения групп, закупок и ключей, оставляя их ID и содержимое локальными.
		foreach (array_merge(array_fill_keys($assignments, ['*']), [
			'lic_items'=>['id','lic_group_id'], 'lic_keys'=>['id','lic_items_id'],
			'soft_version_tag_rules'=>['*'], 'tags_links'=>['*'],
			'comps'=>['id','archived','raw_hash'=>new \yii\db\Expression('SHA2(raw_soft,256)')],
		]) as $table=>$columns) {
			$query = (new Query())->select($columns)->from($table)->orderBy('id');
			if ($table === 'tags_links') $query->where(['model_class'=>[Soft::class, SoftHits::class]]);
			$digest = hash_init('sha256');
			foreach ($query->each(500, $db) as $row) {
				hash_update($digest, Catalog::hash($row));
				if ($table === 'tags_links' && $row['model_class'] === Soft::class) {
					$links['soft'][$row['model_id']]['tags_links'][] = $row['tag_id'];
				}
			}
			$hashes[$table] = hash_final($digest);
		}
		return compact('engines','links','issues','hashes');
	}
}
