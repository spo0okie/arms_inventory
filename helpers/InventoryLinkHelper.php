<?php

namespace app\helpers;

use app\components\LinkObjectWidget;
use app\controllers\ArmsBaseController;
use app\controllers\CompsController;
use app\models\base\ArmsModel;
use app\models\Comps;
use app\models\MaintenanceReqs;
use app\models\Manufacturers;
use app\models\ManufacturersDict;
use app\models\NetIps;
use app\models\Networks;
use app\models\OrgPhones;
use app\models\Services;
use app\models\TechModels;
use app\models\Techs;
use app\models\Users;
use kartik\markdown\Markdown;
use Yii;
use yii\helpers\Html;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;

/** Ссылки на отдельные объекты в синтаксисе плагина inventory для текста и Markdown. */
final class InventoryLinkHelper
{
	private const PATTERN = '~\{\{inventory:([a-z_-]+):([^:|{}\r\n]+)(?::item)?(?:\|([^{}\r\n]+))?\}\}~';

	/** Форматирует текст и заменяет только доступные ссылки {{inventory:тип:ключ[:item][|подпись]}}. */
	public static function renderText(?string $text, bool $markdown = false): string
	{
		$format = static fn($value) => $markdown ? Markdown::convert($value ?? '') : Yii::$app->formatter->asNtext($value);
		if (!str_contains($text ?? '', '{{inventory:') || !Yii::$app instanceof \yii\web\Application) {
			return $format($text);
		}

		// Прячем синтаксис от Markdown: вертикальная черта не должна делить ячейку таблицы,
		// а подчёркивания и звёздочки в ключе и подписи должны оставаться буквальными.
		$prefix = 'arms'.bin2hex(random_bytes(8));
		$matches = [];
		$source = preg_replace_callback(self::PATTERN, static function (array $match) use (&$matches, $prefix) {
			$token = $prefix.count($matches).'x';
			$matches[$token] = $match;
			return $token;
		}, $text);
		if (!$matches || $source === null) return $format($text);
		$html = $format($source);
		$visible = $markdown ? self::markdownTokens($html, $prefix) : $matches;

		// В пределах поля повторный ключ (даже с другой подписью) ищем только один раз.
		$objects = [];
		$links = [];
		foreach ($matches as $token => $match) {
			$links[$token] = Html::encode($match[0]);
			if (!isset($visible[$token])) continue;
			$key = $match[1].':'.$match[2];
			if (!array_key_exists($key, $objects)) {
				$objects[$key] = self::resolve($match[1], $match[2]);
			}
			$model = $objects[$key];
			if (!$model) continue;

			$links[$token] = LinkObjectWidget::widget([
				'model' => $model,
				'static' => true,
				'name' => Html::encode($match[3] ?? self::label($model)),
			]);
		}
		return strtr($html, $links);
	}

	/** Собирает метки из текстовых узлов за один проход. HTML редактора не пересобираем через DOM. */
	private static function markdownTokens(string $html, string $prefix): array
	{
		$doc = new \DOMDocument();
		$doc->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		$xpath = new \DOMXPath($doc);
		$nodes = $xpath->query('//text()[not(ancestor::a or ancestor::code or ancestor::pre or ancestor::script'
			.' or ancestor::style or ancestor::textarea or ancestor::title)]');
		$tokens = [];
		foreach ($nodes as $node) {
			preg_match_all('~'.$prefix.'[0-9]+x~', $node->nodeValue, $found);
			foreach ($found[0] as $token) $tokens[$token] = true;
		}
		return $tokens;
	}

	/** Подпись ссылки без HTML и дополнительных кнопок карточки. */
	private static function label(ArmsModel $model): string
	{
		return (string) match (true) {
			$model instanceof Comps => $model->renderName(),
			$model instanceof NetIps, $model instanceof Networks => $model->text_addr,
			$model instanceof Users => $model->Ename,
			$model instanceof TechModels => $model->nameWithVendor,
			default => $model->name,
		};
	}

	/** Проверяет общее и предметное право просмотра до поиска объекта. */
	private static function canView(string $class): bool
	{
		$view = ArmsBaseController::PERM_VIEW;
		return match (ArmsBaseController::customizeAccessPermission($view)) {
			ArmsBaseController::PERM_EVERYONE => true,
			ArmsBaseController::PERM_AUTHENTICATED => !Yii::$app->user->isGuest,
			default => Yii::$app->user->can($view) || Yii::$app->user->can($view.'-'.StringHelper::class2Id($class)),
		};
	}

	/** Разрешает только известные типы и способы поиска плагина inventory. */
	private static function resolve(string $type, string $key): ?ArmsModel
	{
		$class = match ($type) {
			'comp', 'comps', 'os' => Comps::class,
			'tech', 'techs' => Techs::class,
			'service', 'services' => Services::class,
			'user', 'users' => Users::class,
			'ip', 'ips' => NetIps::class,
			'net', 'network' => Networks::class,
			'org-phone', 'org-phones' => OrgPhones::class,
			'tech_model', 'tech_models' => TechModels::class,
			'maintenance_req', 'maintenance_reqs' => MaintenanceReqs::class,
			default => null,
		};
		if (!$class || !self::canView($class)) return null;
		if ($class === NetIps::class || $class === Networks::class) {
			return $class::findOne(['text_addr' => $key]);
		}
		if (ctype_digit($key)) return $class::findOne(['id' => $key]);

		switch ($class) {
			case Techs::class:
				// Как в TechsController::actionItemByName, инвентарный номер приоритетнее hostname.
				return Techs::findOne(['num' => $key]) ?? Techs::findOne(['hostname' => $key]);
			case Comps::class:
				try {
					return CompsController::searchModel($key);
				} catch (BadRequestHttpException|NotFoundHttpException) {
					return null;
				}
			case Users::class:
				return Users::findOne([str_contains($key, ' ') ? 'Ename' : 'Login' => $key]);
			case MaintenanceReqs::class:
				return MaintenanceReqs::findOne(['name' => $key]);
			case TechModels::class:
				if (substr_count($key, '/') !== 1) return null;
				[$vendor, $short] = explode('/', $key);
				$id = ManufacturersDict::fetchManufacturer($vendor) ?? Manufacturers::findOne(['name' => $vendor])?->id;
				return $id ? TechModels::findOne(['manufacturers_id' => $id, 'short' => $short]) : null;
		}
		return null;
	}
}
