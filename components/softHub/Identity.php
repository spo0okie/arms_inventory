<?php

namespace app\components\softHub;

use DomainException;
use yii\db\Connection;
use yii\db\Query;

/** Устойчивая идентичность ПО и производителей. Чтение никогда не создаёт UUID. */
final class Identity
{
	public const IDS = ['manufacturers'=>'manufacturer_id', 'soft'=>'soft_id'];

	/** UUID v4 в единственной канонической записи. */
	public static function generate(): string
	{
		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 15) | 64);
		$bytes[8] = chr((ord($bytes[8]) & 63) | 128);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}

	/** Не принимаем числа, пустой UUID и неоднозначное представление ключа. */
	public static function check(mixed $uuid): void
	{
		if (!is_string($uuid) || !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid)
			|| $uuid === '00000000-0000-0000-0000-000000000000') {
			throw new DomainException('Некорректный UUID справочника.');
		}
	}

	/** Единственная запись принадлежит самой инсталляции, не дистрибутиву. */
	public static function installation(Connection $db): ?array
	{
		$row = (new Query())->from('soft_hub_installations')->where(['id'=>1])->one($db);
		return $row ?: null;
	}

	/** Привязка только вставкой. Обе стороны соответствия уникальны. */
	public static function bind(Connection $db, string $table, int $id, string $uuid, string $owner): void
	{
		self::check($uuid);
		self::check($owner);
		$db->createCommand()->insert('soft_hub_bindings', [
			self::IDS[$table]=>$id, 'uuid'=>$uuid, 'owner_uuid'=>$owner,
		])->execute();
	}

	/** Явное принятие старого каталога перед автономным поиском дублей или запуском распознавания. */
	public static function ensureLocal(Connection $db): void
	{
		$db->transaction(static function () use ($db) {
			$installation = self::installation($db);
			if (!$installation || $installation['hub_uuid'] !== null) {
				throw new DomainException('Назначение локальных UUID разрешено только в автономном режиме.');
			}
			self::bindMissing($db, $installation['uuid']);
		});
	}

	private static function bindMissing(Connection $db, string $owner): void
	{
		foreach (self::IDS as $table=>$field) {
			$bound = (new Query())->select($field)->from('soft_hub_bindings')->where(['not',[$field=>null]]);
			$ids = (new Query())->select('id')->from($table)->where(['not in','id',$bound])->column($db);
			foreach ($ids as $id) self::bind($db, $table, $id, self::generate(), $owner);
		}
	}

	/** Явное назначение роли. Клиенту запрещено объявлять весь старый справочник своим. */
	public static function initialize(Connection $db, string $role, ?string $hub = null): array
	{
		if (!in_array($role, ['client','hub','standalone'], true) || ($role === 'client') !== ($hub !== null)) {
			throw new DomainException('Укажите client <UUID хаба>, hub или standalone.');
		}
		if ($hub !== null) self::check($hub);
		return $db->transaction(static function () use ($db, $role, $hub) {
			$existing = self::installation($db);
			$uuid = $existing['uuid'] ?? self::generate();
			if ($role === 'client' && $hub === $uuid) throw new DomainException('Клиент совпадает с хабом.');
			$target = $role === 'hub' ? $uuid : $hub;
			if (!$existing) {
				$db->createCommand()->insert('soft_hub_installations', [
					'id'=>1, 'uuid'=>$uuid, 'hub_uuid'=>$target,
				])->execute();
			} elseif ($existing['hub_uuid'] !== $target) {
				throw new DomainException('Роль или хаб уже заданы. Автоматическая смена запрещена.');
			}
			// Только оператор эталона явно принимает в собственность существующий каталог.
			if ($role === 'hub') self::bindMissing($db, $uuid);
			return self::installation($db);
		});
	}
}
