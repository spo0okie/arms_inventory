<?php

use app\controllers\ArmsBaseController;
use yii\helpers\StringHelper;

/** @var yii\gii\generators\crud\Generator $generator */

$controllerClass=StringHelper::basename($generator->controllerClass);
$modelClass=StringHelper::basename($generator->modelClass);
// Общий actionIndex есть у контроллеров ARMS. Учитываем и выбранного в Gii наследника.
$baseClass=is_a($generator->baseControllerClass,ArmsBaseController::class,true)
	? ltrim($generator->baseControllerClass,'\\')
	: ArmsBaseController::class;

echo "<?php\n";
?>

namespace <?= StringHelper::dirname(ltrim($generator->controllerClass,'\\')) ?>;

use <?= $baseClass ?>;
use <?= ltrim($generator->modelClass,'\\') ?>;

/** Стандартные операции с моделью <?= $modelClass ?>. */
class <?= $controllerClass ?> extends <?= StringHelper::basename($baseClass) . "\n" ?>
{
	/** @var string Модель для общих действий контроллера. */
	public $modelClass=<?= $modelClass ?>::class;
}
