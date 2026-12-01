<?php
/**
 * Список пробросов (форвард-записей доступа) — общий для карточек ОС, оборудования,
 * IP-адреса и DNS-имени, чтобы проброс выглядел везде одинаково
 * (docs/dev/access-chains.md, §3).
 *
 * Строка: «адреса входа (DNS-имена) параметры входа → назначение :порт».
 * Стрелка — ссылка на саму запись доступа (правка/подробности там).
 * Модели должны быть загружены с Aces::FORWARDS_WITH (см. Aces::findForwardsTo/From).
 *
 * @var yii\web\View $this
 * @var app\models\Aces[] $models    форвард-записи
 * @var app\models\base\ArmsModel $owner   чья карточка: заголовок берётся из её атрибута
 * @var string $attribute   атрибут владельца (forwardsIn/forwardsOut) — подпись и подсказка на нём
 * @var bool $static_view
 * @var string $tag тег заголовка
 */

use app\components\ListObjectsWidget;
use app\components\ModelFieldWidget;
use app\components\widgets\page\ModelWidget;
use app\models\NetIps;
use yii\helpers\Html;

if (!isset($static_view)) $static_view = false;
if (!isset($tag)) $tag = 'h4';
if (empty($models)) return;

$lines = [];
foreach ($models as $ace) {
	//адреса входа с DNS-именами, которые на них указывают
	$entryList = ListObjectsWidget::inline($ace->netIps, itemRenderer: static function($ip) {
		$ignoreHints = [];
		foreach ($ip->dnsNames as $dnsName) {
			$ignoreHints[]=$dnsName->fqdn;
			$ignoreHints[]=$dnsName->host;
		}
		return ModelWidget::widget([
			'model' => $ip,
			'options' => [
				'static_view' => true,
				'rendered_comment' => $ignoreHints,
			]
		])
			. ListObjectsWidget::inline($ip->dnsNames, ['static_view'=>true], ', ', ' <span class="small">({items})</span>');
	});
	//субъект задан не адресом (сеть, ОС, сервис, текст) — показываем как есть
	if (!$ace->netIps) $entryList = ListObjectsWidget::inline($ace->subjects, ['static_view'=>true]);

	$resource = $ace->acl->resource ?? null;
	//назначение задано адресом — показываем и узел, которому он принадлежит
	if ($resource instanceof NetIps) {
		$nodes = array_merge($resource->comps, $resource->techs);
		$ignoreHints = [];
		foreach ($resource->comps as $node) {
			$ignoreHints[] = $node->fqdn;
			$ignoreHints[] = $node->name;
		}
		foreach ($resource->techs as $node) {
			if ($node->fqdn) $ignoreHints[] = $node->fqdn;
			if ($node->name) $ignoreHints[] = $node->name;
			if ($node->num) $ignoreHints[] = $node->num;
		}
		$target = ModelWidget::widget([
			'model' => $resource,
			'options' => [
				'static_view' => true,
				'rendered_comment' => $ignoreHints,
			],
		])
			.ListObjectsWidget::inline($nodes, ['static_view'=>true], ', ', ' <span class="small">({items})</span>');
	} else	$target = is_object($resource)
		? ModelWidget::widget(['model' => $resource, 'options' => ['static_view' => true]])
		: Html::encode((string)$resource);

	//стрелка — ссылка на запись доступа
	$arrow = $this->render('/aces/item', [
		'model' => $ace, 'static_view' => true,
		'name' => '<span class="fas fa-long-arrow-alt-right"></span>',
	]);

	foreach ($ace->forwardRules as $rule) {
		$lines[] = $entryList
			. ($rule['ext'] !== '' ? ' <span class="text-monospace small">' . Html::encode($rule['ext']) . '</span>' : '')
			. ' ' . $arrow . ' ' . $target
			. ($rule['int'] !== '' ? '<span class="text-monospace small">:' . Html::encode($rule['int']) . '</span>' : '');
	}
}

if (!count($lines)) return;

echo ModelFieldWidget::renderFieldTitle($owner, $attribute, null, $tag);
echo Html::tag('p', implode('<br />', $lines), ['class' => 'forwards-list']);
