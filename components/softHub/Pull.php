<?php

namespace app\components\softHub;

use DomainException;
use Throwable;
use Yii;
use yii\db\{Connection,Query};

/** Обычный обмен с принятым хабом. Никогда не выполняет начальное сопоставление по имени. */
final class Pull
{
	/** Исходное состояние для сравнения с локальными полями и предложениями. */
	public static function baseline(Connection $db): array
	{
		$last = Publication::latest($db);
		if ($last) return $last['snapshot'];
		$json = (new Query())->select('checks')->from('soft_hub_imports')->where(['not',['accepted_at'=>null]])->scalar($db);
		if (!$json) throw new DomainException('Не пройдена приёмка исходного снимка.');
		return json_decode($json,true,64,JSON_THROW_ON_ERROR)['snapshot'];
	}

	private static function client(Connection $db): array
	{
		$row = Identity::installation($db);
		if (!$row || !$row['revision'] || !$row['hub_uuid'] || $row['hub_uuid']===$row['uuid']) {
			throw new DomainException('Требуется прошедший приёмку клиент.');
		}
		return $row;
	}

	private static function fail(Connection $db, string $stage, Throwable $error): never
	{
		$db->createCommand()->insert('soft_hub_errors', [
			'stage'=>$stage,'created_at'=>gmdate('Y-m-d H:i:s'),
			'detail'=>$error instanceof DomainException ? mb_substr($error->getMessage(),0,2000) : get_class($error),
		])->execute();
		throw $error;
	}

	/** Сеть вне блокировки. Курсор, контроль рескана, соответствия и определения — одна транзакция. */
	public static function sync(Connection $db, ?callable $transport = null): string
	{
		if ((Yii::$app->params['soft.hub.pull'] ?? false) !== true) throw new DomainException('Pull выключен.');
		self::client($db);
		try {
			$release = $transport ? $transport() : HubTransport::request('soft-hub-release');
			return WriteGuard::run($db,static function (WriteGuard $guard) use ($db,$release) {
				$client = self::client($db);
				$old = Publication::latest($db);
				$map = Publication::validate($release,$client['hub_uuid'],$old);
				if ($old === $release) return 'current';
				self::checkQueued($db);
				$baseline = self::baseline($db);
				if ($baseline['manifest']['revision'] !== $client['revision']) throw new DomainException('Не совпадает текущая ревизия.');
				$doc = $release['snapshot'];
				if (!$old && $doc['manifest']['revision'] !== $client['revision']) {
					throw new DomainException('Первый выпуск должен подтвердить принятую ревизию. Нужен её опубликованный файл.');
				}
				$changes = Publication::changes($baseline,$doc,$map);
				$planner = new Planner();
				$existing = $planner->build($db,$baseline);
				self::checkPlan($existing,true);
				$plan = $planner->build($db,$doc,[],$map);
				self::checkPlan($plan,false);
				$checks = Onboarding::write($db,$guard,$plan,false);
				Publication::record($db,$release,$changes,$checks);
				$db->createCommand()->update('soft_hub_installations',['revision'=>$plan['revision']],['id'=>1])->execute();
				Proposal::reconcile($db,$doc);
				return 'applied';
			});
		} catch (Throwable $error) {
			self::fail($db,'pull',$error);
		}
	}

	private static function checkPlan(array $plan, bool $baseline): void
	{
		if ($plan['issues']) throw new DomainException('Конфликт: '.json_encode(array_slice($plan['issues'],0,10), JSON_UNESCAPED_UNICODE));
		foreach (Identity::IDS as $table=>$_) {
			if ($baseline && $plan['actions']['new'][$table]) throw new DomainException("Локально удалены строки $table.");
			foreach ($plan['actions'][$table] as $entry) {
				if (!$entry['uuid'] || ($baseline && $entry['changes'])) {
					throw new DomainException("Локальное расхождение $table #{$entry['id']}: ".implode(', ',$entry['changes']));
				}
			}
		}
		if ($baseline) foreach (['manufacturers_dict','soft_components'] as $table) {
			if (in_array('create',array_column($plan['actions'][$table],'action'),true)) throw new DomainException("Нет связи $table.");
		}
	}

	private static function checkQueued(Connection $db): int
	{
		$count = 0;
		foreach ((new Query())->from('soft_hub_releases')->where(['verified_at'=>null])->orderBy('number')->all($db) as $row) {
			$checks = json_decode($row['checks'],true,64,JSON_THROW_ON_ERROR);
			Acceptance::verifyRescan($db,$checks['expected']);
			$db->createCommand()->update('soft_hub_releases',['verified_at'=>gmdate('Y-m-d H:i:s')],['number'=>$row['number']])->execute();
			$count++;
		}
		return $count;
	}

	/** Повторная сверка не загружает и не применяет выпуск заново. */
	public static function verify(Connection $db): int
	{
		self::client($db);
		try {
			return WriteGuard::run($db,static fn()=>self::checkQueued($db));
		} catch (Throwable $error) {
			self::fail($db,'rescan',$error);
		}
	}
}
