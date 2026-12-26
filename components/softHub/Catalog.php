<?php

namespace app\components\softHub;

use DomainException;
use yii\db\Connection;
use yii\db\Query;

/** Один согласованный срез БД для снимка либо локального отчёта. */
final class Catalog
{
	public const TABLES = [
		'soft_hub_installations','soft_hub_bindings','manufacturers','manufacturers_dict','soft','soft_components',
	];

	/** В отдельной транзакции сервер сам запрещает DML, включая ошибочную запись из обработчика. */
	public static function read(Connection $db, callable $reader): mixed
	{
		if ($db->getTransaction()) throw new DomainException('Чтение требует отдельной транзакции.');
		$db->createCommand('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY')->execute();
		return $db->transaction($reader);
	}

	/** Движок проверяется на конкретной инсталляции, а не по дампу. */
	public static function engines(Connection $db, array $tables): array
	{
		$engines = (new Query())->select(['engine'=>'ENGINE','name'=>'TABLE_NAME'])
			->from('information_schema.TABLES')->where('TABLE_SCHEMA=DATABASE()')
			->andWhere(['TABLE_NAME'=>$tables])->orderBy('TABLE_NAME')->indexBy('name')->column($db);
		foreach ($tables as $table) {
			if (empty($engines[$table])) throw new DomainException("Нет таблицы $table.");
		}
		return $engines;
	}

	/** Читает обе стороны реестра, включая локальные исключения. */
	public static function load(Connection $db): array
	{
		$catalog = ['installation'=>Identity::installation($db)];
		foreach (self::engines($db, self::TABLES) as $table=>$engine) {
			if ($engine !== 'InnoDB') throw new DomainException("Для снимка нужен InnoDB: $table.");
		}
		foreach (Identity::IDS as $table=>$field) {
			$catalog[$table] = (new Query())->select(['t.*','b.uuid','b.owner_uuid'])->from(['t'=>$table])
				->leftJoin(['b'=>'soft_hub_bindings'], "b.$field=t.id")->indexBy('id')->orderBy('t.id')->all($db);
		}
		foreach (['manufacturers_dict','soft_components'] as $table) {
			$catalog[$table] = (new Query())->from($table)->indexBy('id')->orderBy('id')->all($db);
		}
		return $catalog;
	}

	/** Хеш учитывает порядок массивов, объекты создаются с фиксированным порядком ключей. */
	public static function hash(mixed $value): string
	{
		return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
	}

	/** Снимки и планы всегда пишутся в новый локальный файл. */
	public static function save(string $file, array $document): void
	{
		if (!stream_is_local($file) || str_contains($file, '://')) throw new DomainException('Нужен локальный путь.');
		$json = json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
		$stream = @fopen($file, 'xb');
		if (!$stream) throw new DomainException("Не удалось создать новый файл $file.");
		try {
			if (fwrite($stream, $json) !== strlen($json) || !fflush($stream) || !fsync($stream)) {
				throw new DomainException("Ошибка записи $file.");
			}
		} catch (\Throwable $error) {
			fclose($stream);
			unlink($file);
			throw $error;
		}
		fclose($stream);
	}

	/** Только локальный JSON, без неявных сетевых обращений. */
	public static function open(string $path): array
	{
		if (!stream_is_local($path) || str_contains($path, '://') || !is_file($path)) {
			throw new DomainException('Нужен локальный файл.');
		}
		$data = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
		if (!is_array($data)) throw new DomainException('Ожидался JSON-объект.');
		return $data;
	}
}
