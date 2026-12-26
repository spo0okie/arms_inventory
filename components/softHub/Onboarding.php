<?php

namespace app\components\softHub;

use DomainException;
use yii\db\{Connection, Query};

/** Подключение только по подтверждённому локальному отчёту и проверенной копии. */
final class Onboarding
{
	/** Оператор подтверждает восстановление на отдельной БД, совместимость и остановку внешних писателей. */
	public static function apply(Connection $db, array $plan, string $backup, array $approval): string
	{
		$hash = Catalog::hash($plan);
		$operator = trim($approval['operator'] ?? '');
		if ($operator === '' || mb_strlen($operator)>128 || ($approval['plan_hash'] ?? '') !== $hash
			|| ($approval['maintenance'] ?? false) !== true || ($approval['compatible'] ?? false) !== true
			|| ($approval['restore_tested'] ?? false) !== true || !stream_is_local($backup)
			|| str_contains($backup, '://') || !is_file($backup) || !filesize($backup)
			|| !hash_equals(hash_file('sha256',$backup), $approval['backup_hash'] ?? '')) {
			throw new DomainException('Нужны утверждение плана, окно обслуживания и проверенная резервная копия.');
		}
		return WriteGuard::run($db, static function (WriteGuard $guard) use ($db,$plan,$hash,$operator,$approval) {
			$imports = (new Query())->from('soft_hub_imports');
			if ((clone $imports)->where(['plan_hash'=>$hash])->exists($db)) return $hash;
			if ($imports->exists($db) || (Identity::installation($db)['revision'] ?? null)) {
				throw new DomainException('Уже есть импорт. Используйте приёмку или pull.');
			}
			$fresh = (new Planner())->build($db, $plan['release'] ?? $plan['snapshot'], $plan['decisions']);
			if ($fresh['issues'] || $hash !== Catalog::hash($fresh)) throw new DomainException('Конфликт или устаревший план.');
			if (!$fresh['installation']) Identity::initialize($db, 'standalone');
			$checks = self::write($db, $guard, $fresh, true);
			$checks['signature'] = Acceptance::signature($db);
			$checks['snapshot'] = $fresh['snapshot'];
			if (isset($fresh['release'])) $checks['release'] = $fresh['release'];
			$db->createCommand()->insert('soft_hub_imports', [
				'plan_hash'=>$hash, 'revision'=>$fresh['revision'], 'operator'=>$operator,
				'backup_hash'=>$approval['backup_hash'], 'created_at'=>gmdate('Y-m-d H:i:s'),
				'checks'=>json_encode($checks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
			])->execute();
			return $hash;
		});
	}

	/** Единая запись для первичной загрузки и уже проверенного обновления в транзакции. */
	public static function write(Connection $db, WriteGuard $guard, array $plan, bool $initial): array
	{
		if ($plan['issues']) throw new DomainException('Есть неразрешённые конфликты.');
		$doc = $plan['snapshot'];
		$actions = $plan['actions'];
		$own = Identity::installation($db)['uuid'];
		$hub = $doc['manifest']['hub_uuid'];
		$ids = $map = [];
		$scan = $initial;
		foreach ($plan['engines'] as $table=>$engine) {
			if ($engine !== 'InnoDB' && !in_array($table,['soft_in_lists','soft_lists'],true)) {
				throw new DomainException("Не согласован движок $table.");
			}
		}
		foreach ($actions['soft'] as $entry) {
			if ($entry['action']==='move' || array_intersect(['items','additional','manufacturers_id'],$entry['changes'])) $scan = true;
		}
		if ($actions['new']['soft'] || in_array('create',array_column($actions['manufacturers_dict'],'action'),true)) $scan = true;
		$before = $scan ? Acceptance::recognize($db) : [];
		foreach (Identity::IDS as $table=>$field) {
			foreach ($actions[$table] as $id=>$entry) {
				if ($entry['action']==='local') {
					if (!$entry['uuid']) Identity::bind($db,$table,$id,Identity::generate(),$own);
				} elseif (in_array($entry['action'],['keep','bind'],true)) {
					$uuid = $entry['target_uuid'];
					$ids[$table][$uuid] = $id;
					if ($entry['action']==='bind') Identity::bind($db,$table,$id,$uuid,$hub);
				}
			}
			foreach ($doc[$table] as $item) {
				$uuid = $item['uuid'];
				$values = array_intersect_key($item, array_flip(Snapshot::FIELDS[$table]));
				if ($table === 'soft') $values['manufacturers_id'] = $ids['manufacturers'][$item['manufacturer_uuid']];
				if (isset($ids[$table][$uuid])) {
					$id = $ids[$table][$uuid];
					$changes = array_intersect_key($values, array_flip($actions[$table][$id]['changes']));
					if ($changes) $db->createCommand()->update($table,$changes,['id'=>$id])->execute();
				} else {
					$db->createCommand()->insert($table,$values)->execute();
					$id = $ids[$table][$uuid] = (int)$db->lastInsertID;
					Identity::bind($db,$table,$id,$uuid,$hub);
				}
			}
			if ($table === 'manufacturers') {
				foreach ($actions['manufacturers_dict'] as $word) {
					if ($word['action']==='create') $db->createCommand()->insert('manufacturers_dict',[
						'word'=>$word['word'],'manufacturers_id'=>$ids[$table][$word['manufacturer_uuid']],
					])->execute();
				}
			}
		}
		foreach ($actions['soft'] as $id=>$entry) {
			if ($entry['action']==='move') $map[$id] = $ids['soft'][$entry['target_uuid']];
		}
		$movedHosts = $map ? (new Query())->select('comp_id')->from('soft_hits')
			->where(['soft_id'=>array_keys($map)])->distinct()->column($db) : [];
		$guard->transfer($map);
		foreach ($actions['soft_components'] as $edge) {
			if ($edge['action']==='create') $db->createCommand()->insert('soft_components',[
				'parent_id'=>$ids['soft'][$edge['parent_uuid']], 'component_id'=>$ids['soft'][$edge['component_uuid']],
			])->execute();
		}
		if ($map) {
			$db->createCommand()->delete('soft_hub_bindings',['soft_id'=>array_keys($map),'owner_uuid'=>$hub])->execute();
			if ($db->createCommand()->delete('soft',['id'=>array_keys($map)])->execute() !== count($map)) {
				throw new DomainException('Неполный вывод старых карточек.');
			}
		}
		// Проверяем результат заново, включая внешние ключи, словарь, сохранённые исключения и граф.
		$check = (new Planner())->build($db,$doc);
		if ($check['issues']) throw new DomainException('Ошибка проверки каталога: '.json_encode($check['issues']));
		foreach (Identity::IDS as $table=>$_) {
			if ($check['actions']['new'][$table] || array_filter(array_column($check['actions'][$table],'changes'))) {
				throw new DomainException("Не подтверждены определения $table.");
			}
		}
		$expected = $scan ? Acceptance::recognize($db) : [];
		Acceptance::preserved($before,$expected,$map);
		$moved = array_fill_keys($movedHosts,true);
		if (!$initial) $expected = array_filter($expected,static fn($pairs,$id)=>$pairs!==($before[$id] ?? [])
			|| isset($moved[$id]) || array_intersect(array_column($pairs,0),$map), ARRAY_FILTER_USE_BOTH);
		$guard->enqueue(array_keys($expected));
		return compact('map','ids','expected');
	}
}
