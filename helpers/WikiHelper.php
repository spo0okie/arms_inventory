<?php

namespace app\helpers;

use yii\helpers\Url;
use Yii;

class WikiHelper
{
	public const CONFLUENCE='confluence';
	public const DOKUWIKI='doku';
	
	
	public static $confluencePage='/pages/viewpage.action?pageId=';
	
	/**
	 * Проверяет, что URL - это ссылка на DokuWiki
	 * @param $url
	 * @return bool
	 */
	public static function urlIsWiki($url) {
		return (!empty(Yii::$app->params['wikiUrl'])
			&&
			!empty(Yii::$app->params['wikiUser'])
			&&
			!empty(Yii::$app->params['wikiPass'])
			&&
			strpos($url, Yii::$app->params['wikiUrl']) === 0
		);
	}
	
	/**
	 * Проверяет, что URL - это ссылка на Confluence
	 * @param $url
	 * @return bool
	 */
	public static function urlIsConfluence($url) {
		return (!empty(Yii::$app->params['confluenceUrl'])
			&&
			!empty(Yii::$app->params['confluenceUser'])
			&&
			!empty(Yii::$app->params['confluencePass'])
			&&
			strpos($url, Yii::$app->params['confluenceUrl'].static::$confluencePage) === 0
		);
	}
	
	/**
	 * Возвращает тип вики по URL
	 * @return string
	 */
	public static function wikiUrlType($url) {
		if (static::urlIsWiki($url)) return static::DOKUWIKI;
		if (static::urlIsConfluence($url)) return static::CONFLUENCE;
		return '';
	}
	
	/**
	 * Возвращает base URL вики на основании типа вики
	 * @param $url
	 * @return string
	 */
	public static function wikiUrl($type) {
		if ($type==static::DOKUWIKI) {
			return Yii::$app->params['wikiUrl'];
		}
		if ($type==static::CONFLUENCE) {
			return Yii::$app->params['confluenceUrl'];
		}
		return '';
	}
	
	public static function fetchJsonRpc($method, $params)
	{
		$wikiUrl = Yii::$app->params['wikiUrl'];
		$arrContextOptions = [
			"http" => [
				"header" => "Authorization: Basic " . base64_encode(
					Yii::$app->params['wikiUser'] . ":" .
					Yii::$app->params['wikiPass']
				)."\r\n"
					.'Content-Type: application/json',
				'method' => 'POST',
				'content' => json_encode([
					'method' => $method,
					'params' => $params,
				],JSON_UNESCAPED_UNICODE),
			],
			"ssl" => [
				"verify_peer" => false,
				"verify_peer_name" => false,
			],
		];
		
		$page = @file_get_contents(
			$wikiUrl . 'lib/exe/jsonrpc.php',
			false,
			stream_context_create($arrContextOptions)
		);
		if ($page === false) return false;
		return json_decode($page, true)['result']??false;
	}
	
	public static function dokuwikiRender($text) {
		$wikiUrl = Yii::$app->params['wikiUrl'];
		
		$arrContextOptions = [
			"http" => [
				"header" => "Authorization: Basic " . base64_encode(
						Yii::$app->params['wikiUser'] . ":" .
						Yii::$app->params['wikiPass']
					),
				'method' => 'POST',
				'content' => $text,
			],
			"ssl" => [
				"verify_peer" => false,
				"verify_peer_name" => false,
			],
		];
		
		return @file_get_contents(
			$wikiUrl . 'lib/exe/ajax.php?call=inventory&action=render',
			false,
			stream_context_create($arrContextOptions)
		);
	}
	
	/**
	 * Правит ссылки в html
	 * @param $html
	 * @param $wikiUrl
	 * @return array|string|string[]|null
	 */
	public static function parseWikiHtml($html, $wikiUrl) {
		
		$html = str_replace('href="/', 'href="' . $wikiUrl , $html);
		$html = str_replace('href=\'/','href=\'' . $wikiUrl , $html);
		$html = str_replace('src="/',  'src="' . $wikiUrl , $html);
		$html = str_replace('src=\'/', 'src=\'' . $wikiUrl , $html);
		return static::normalizeInventoryTooltips($html);
	}

	/** Переводит адрес прокси inventory в локальный маршрут ARMS, в том числе при публикации в /web. */
	private static function inventoryTooltipUrl(string $url): ?string
	{
		$base = Url::appBase();
		$path = parse_url($url, PHP_URL_PATH);
		if (is_string($path) && str_ends_with($path, '/lib/exe/ajax.php')) {
			parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $params);
			if (($params['call'] ?? '') !== 'inventory' || ($params['action'] ?? '') !== 'ttip') return null;
			$route = $params['data'] ?? null;
		} elseif (str_starts_with($url, $base.'/')) {
			// В свежем кэше адрес уже содержит префикс приложения.
			$route = substr($url, strlen($base));
		} else {
			return null;
		}

		return is_string($route) && preg_match('~\A/[\w-]+/ttip[\w-]*(?:\?[^#\x00-\x1f]*)?\z~', $route)
			? $base.$route : null;
	}

	/** Подставляет адреса подсказок в HTML статьи и в JSON, который DokuWiki передаёт вместе со схемой. */
	public static function normalizeInventoryTooltips(string $html): string
	{
		if (!str_contains($html, 'qtip_ajxhrf')) return $html;

		// В обычной статье меняем только атрибуты, указывающие на прокси DokuWiki.
		$html = preg_replace_callback('~(\s)qtip_ajxhrf\s*=\s*(["\'])([^"\']*?/lib/exe/ajax\.php\?[^"\']*)\2~i', static function ($match) {
			$url = static::inventoryTooltipUrl(html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
			return $url === null ? '' : $match[1].'qtip_ajxhrf="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'"';
		}, $html);

		// Меняем только атрибут data-links. Повторная сериализация всей страницы может испортить вложенный SVG.
		return preg_replace_callback('~<template\b(?:[^>"\']++|"[^"]*"|\'[^\']*\')*>~i', static function ($tag) {
			if (!str_contains($tag[0], 'inventory-mermaid-links')) return $tag[0];
			return preg_replace_callback('~(\sdata-links\s*=\s*)(["\'])(.*?)\2~s', static function ($attr) {
				$links = json_decode(html_entity_decode($attr[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
				if (!is_object($links)) return $attr[0];
				$changed = false;
				foreach ($links as $link) {
					if (!is_object($link) || !property_exists($link, 'qtip_ajxhrf')) continue;
					$value = $link->qtip_ajxhrf;
					$url = is_string($value) ? static::inventoryTooltipUrl($value) : null;
					if ($url !== null && $url === $value) continue;
					if ($url === null) unset($link->qtip_ajxhrf);
					else $link->qtip_ajxhrf = $url;
					$changed = true;
				}
				if (!$changed) return $attr[0];
				return $attr[1].'"'.htmlspecialchars(json_encode($links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8').'"';
			}, $tag[0]);
		}, $html);
	}
	public static function fetchConfluence($pageName)
	{
		$wikiUrl= Yii::$app->params['confluenceUrl'];
		$arrContextOptions = [
			"http" => [
				"header" => "Authorization: Basic " . base64_encode(Yii::$app->params['confluenceUser'] . ":" . Yii::$app->params['confluencePass']),
			],"ssl" => ["verify_peer" => false,	"verify_peer_name" => false,],
		];
		$page = @file_get_contents($wikiUrl.'/rest/api/content/'.$pageName.'?expand=body.storage',
			false,
			stream_context_create($arrContextOptions)
		);
		if ($page===false) return "Ошибка получения детального описания из Wiki";
		
		$page=json_decode($page);
		if (
			!is_object($page)
			||
			!property_exists($page,'body')
			||
			!property_exists($page->body,'storage')
			||
			!property_exists($page->body->storage,'value')
		) return "Ошибка расшифровки JSON детального описания из Wiki";
		return $page->body->storage->value;
	}
	
}