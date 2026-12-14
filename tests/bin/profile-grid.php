<?php
/** Замер одного списка в отдельном процессе. Примеры запуска в docs/dev/table-sql.md. */
use app\components\DynaGridWidget;
use app\tests\_support\GridModelCounter;
use kartik\dynagrid\DynaGrid;
use yii\log\Logger;

if (PHP_SAPI !== 'cli') exit(1);
chdir(dirname(__DIR__, 2));
[$route, $query] = array_pad(explode('?', $argv[1] ?? '', 2), 2, '');
$local = ($argv[2] ?? '') === '--local';

// Разрешаем только списки с каталогом колонок и перечисленные отдельно экраны.
$index = preg_match('~^(schedules/)?([a-z0-9-]+)/index$~D', $route, $parts)
    && !in_array($parts[2], ['arms', 'lic-links', 'history'], true)
    && is_file(($parts[1] ? 'modules/schedules/' : '') . "views/$parts[2]/columns.php");
if ((!$index && !in_array($route, [
    'techs/arms', 'services/index-tree', 'services/children-tree', 'segments/list',
    'maintenance-jobs/index-tree', 'maintenance-jobs/children-tree', 'history/journal',
], true)) || ($argc > 2 && !$local) || $argc > 3) {
    fwrite(STDERR, "php tests/bin/profile-grid.php \"services/children-tree?id=3\" [--local]\n");
    exit(1);
}

// В режиме test грид принудительно показывает все колонки. Измеряем штатную раскладку.
define('YII_ENV', 'profile');
define('YII_DEBUG', true);
define('YII_ENABLE_ERROR_HANDLER', false);
// Неверный параметр либо ошибка БД не должны превращаться в HTML или отчёт с нулём строк.
set_exception_handler(static function (Throwable $error) {
    // Сообщение исключения Yii может содержать значения SQL. Для диагностики оставляем код СУБД.
    $code = $error instanceof yii\db\Exception ? ' SQL ' . ($error->errorInfo[1] ?? $error->getCode()) : '';
    fwrite(STDERR, get_class($error) . $code . ' ' . basename($error->getFile()) . ':' . $error->getLine() . PHP_EOL);
    exit(1);
});
$_SERVER['SCRIPT_FILENAME'] = getcwd() . '/web/index-test.php';
$_SERVER['SCRIPT_NAME'] = '/web/index-test.php';
$_SERVER['REQUEST_URI'] = $_SERVER['SCRIPT_NAME'] . '/' . $argv[1];
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require 'vendor/autoload.php';
require 'vendor/yiisoft/yii2/Yii.php';

$config = require 'config/test-web.php';
unset($config['components']['db_root']);
$db = &$config['components']['db'];
if ($local) {
    $connection = require 'config/db-local.php';
    if (empty($connection['dsn'])) throw new InvalidArgumentException('В db-local.php отсутствует dsn');
    $db = array_merge($db, $connection);
}
$afterOpen = $db['on afterOpen'];
// Ограничение касается только соединения этого процесса, включая повторное открытие.
$db['on afterOpen'] = static function ($event) use ($afterOpen) {
    $afterOpen($event);
    $event->sender->createCommand('SET SESSION TRANSACTION READ ONLY')->execute();
};
$config['params']['integrations'] = [];
$config['params']['notify.enable'] = false;
// Для подсчёта строк хватает серверной разметки, публикация JS и CSS не требуется.
$config['components']['assetManager']['bundles'] = false;
$config['components']['session'] = ['class' => yii\web\CacheSession::class, 'cache' => new yii\caching\ArrayCache()];
$config['components']['request']['scriptUrl'] = $_SERVER['SCRIPT_NAME'];
$app = new yii\web\Application($config);
$app->db->open();
Yii::$container->set(DynaGridWidget::class, ['storage' => DynaGrid::TYPE_SESSION]);
parse_str($query, $params);
$app->request->setQueryParams($params);
// Kartik может перекрывать per-page размером страницы по умолчанию.
if (isset($params['per-page'])) {
    $size = filter_var($params['per-page'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$size) throw new InvalidArgumentException('Размер страницы должен быть положительным числом');
    $app->getModule('dynagrid')->defaultPageSize = $size;
}
[$controller, $action] = $app->createController($route);
$app->controller = $controller;
$controller->layout = false;

// Начало профиля Yii соответствует выполнению команды после проверки кэша запросов.
$logger = Yii::getLogger();
$logger->flushInterval = 0;
$logger->traceLevel = 16;
$logger->messages = [];
$app->db->enableLogging = false;
$app->db->enableProfiling = true;
$models = GridModelCounter::measure(static function () use ($controller, $action, $params, &$html) {
    $html = $controller->runAction($action, $params);
});
$sources = $unique = $columns = [];
$schema = $maxJoins = 0;
foreach ($logger->messages as [$sql, $level, $category, , $trace]) {
    if ($level !== Logger::LEVEL_PROFILE_BEGIN || $category !== 'yii\db\Command::query') continue;
    if (preg_match('~^\s*SHOW\b|\bINFORMATION_SCHEMA\b~i', $sql)) {
        $schema++;
        continue;
    }
    // Yii оборачивает части UNION в скобки. Весь пакет считается одним обращением к БД.
    if (!preg_match('~^[\s(]*(SELECT|WITH)\b~i', $sql)) continue;
    // Учитываем точные повторы с параметрами, в отчёт значения и сам SQL не попадают.
    $unique[hash('sha256', $sql)] = true;
    $maxJoins = max($maxJoins, preg_match_all('~\bJOIN\b~i', $sql));
    $path = [];
    foreach ($trace as $frame) {
        $file = str_replace('\\', '/', $frame['file']);
        if (str_contains($file, '/vendor/')) continue;
        $place = substr($file, strlen(getcwd()) + 1) . ':' . $frame['line'];
        if (count($path) < 4) $path[] = $place;
        // Место вызова из колонки бывает глубже первых четырёх кадров, особенно у дерева.
        if (str_ends_with($file, '/columns.php')) {
            $columns[$place] = ($columns[$place] ?? 0) + 1;
            break;
        }
    }
    $source = implode(' ← ', $path) ?: 'Yii';
    $sources[$source] = ($sources[$source] ?? 0) + 1;
}
arsort($sources);
$total = array_sum($sources);
echo json_encode([
    'route' => $route,
    'rows' => preg_match_all('~<tr\b[^>]*\bdata-key=~i', $html),
    'selects' => $total,
    'repeats' => $total - count($unique),
    'maxJoins' => $maxJoins,
    'schema' => $schema,
    'loaded' => array_sum($models),
    'models' => (object)$models,
    'columns' => $columns,
    'sources' => $sources,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
