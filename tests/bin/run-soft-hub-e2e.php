<?php

use app\components\softHub\IdentityBootstrap;
use yii\console\Application;
use yii\db\Connection;

/** Ручной прогон. Не создаёт и не удаляет базы. Выполнять на двух одноразовых учебных копиях. */
if (PHP_SAPI !== 'cli') exit(1);
$port = filter_var(getenv('SOFT_HUB_TEST_PORT'), FILTER_VALIDATE_INT, [
	'options'=>['min_range'=>1024, 'max_range'=>65535],
]);
$path = getenv('SOFT_HUB_TEST_DATADIR');
if (!$port || $port === 3306 || !$path || str_contains($path, '://')
	|| str_starts_with(str_replace('\\', '/', $path), '//') || !is_dir($path) || !realpath($path)) {
	fwrite(STDERR, "Задайте SOFT_HUB_TEST_PORT (1024–65535, кроме 3306) и локальный SOFT_HUB_TEST_DATADIR.\n");
	exit(64);
}
$dir = realpath($path);
define('YII_ENV', 'test');
define('YII_DEBUG', true);
define('YII_ENABLE_ERROR_HANDLER', false);
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
require $root.'/vendor/yiisoft/yii2/Yii.php';

// Не наследовать DSN, реплики, ключи провайдеров и настройки транспорта из локальной конфигурации.
$open = static function (string $name) use ($root, $port, $dir): Connection {
	$config = require $root.'/config/db.php';
	unset($config['class']);
	$config['dsn'] = "mysql:host=127.0.0.1;port=$port;dbname=$name";
	$config['username'] = getenv('SOFT_HUB_TEST_USER') ?: 'root';
	$password = getenv('SOFT_HUB_TEST_PASSWORD');
	$config['password'] = $password === false ? '' : $password;
	$config['enableSchemaCache'] = $config['enableLogging'] = $config['enableProfiling'] = false;
	$after = $config['on afterOpen'];
	$config['on afterOpen'] = static function ($event) use ($after, $name, $port, $dir): void {
		$guard = $event->sender->createCommand('SELECT DATABASE() AS db_name, @@port AS port, @@datadir AS data_dir')->queryOne();
		if ($guard['db_name'] !== $name || (int)$guard['port'] !== $port || realpath($guard['data_dir']) !== $dir) {
			throw new RuntimeException('SoftHub E2E: неверная БД, порт или datadir');
		}
		$after($event);
	};
	return new Connection($config);
};

try {
	$client = $open('client_test');
	$hub = $open('hub_test');
	new Application([
		'id'=>'arms-hub-e2e', 'basePath'=>$root, 'bootstrap'=>[IdentityBootstrap::class],
		'params'=>require $root.'/config/params.php',
		'components'=>[
			'db'=>$client, 'cache'=>['class'=>yii\caching\ArrayCache::class],
			'notifier'=>['class'=>app\components\Notifier::class],
			'user'=>['class'=>app\models\Users::class, 'identityClass'=>app\models\Users::class],
			'authManager'=>['class'=>yii\rbac\DbManager::class],
		],
	]);
	$result = (require __DIR__.'/soft-hub-e2e.php')($hub, $client);
	echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), PHP_EOL;
} catch (Throwable $error) {
	$message = str_starts_with($error->getMessage(), 'SoftHub E2E:') ? $error->getMessage() : get_class($error);
	fwrite(STDERR, $message.' '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
	exit(1);
}
