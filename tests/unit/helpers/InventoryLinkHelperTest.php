<?php

namespace tests\unit\helpers;

use app\helpers\InventoryLinkHelper;
use app\models\Services;
use app\types\TextType;
use Codeception\Test\Unit;
use Yii;

/** Кросс-ссылки в обычном тексте и Markdown на данных arms_demo.sql. */
class InventoryLinkHelperTest extends Unit
{
	/** Проверяет переходы и подсказки для всех поддерживаемых видов объектов. */
	public function testTargets(): void
	{
		foreach ([
			'os:wks-03' => 'comps/view?id=5',
			'tech:МСК-ПК-0003' => 'techs/view?id=5',
			'techs:chl-sw-access' => 'techs/view?id=23',
			'service:6:item' => 'services/view?id=6',
			'user:KimSadovskiy' => 'users/view?id=3',
			'users:Садовский Ким Тарасович' => 'users/view?id=3',
			'ip:10.0.0.1' => 'net-ips/view?id=31',
			'network:10.20.75.0/24' => 'networks/view?id=1',
			'org-phones:1' => 'org-phones/view?id=1',
			'tech_model:3COM/Baseline Switch 2952-SFP' => 'tech-models/view?id=127',
			'maintenance_req:DemoLab GFS' => 'maintenance-reqs/view?id=9900',
		] as $key => $route) {
			$html = InventoryLinkHelper::renderText('{{inventory:'.$key.'}}');
			$this->assertStringContainsString('/'.$route.'"', $html, $key);
			$this->assertStringContainsString(str_replace('/view', '/ttip', $route), $html, $key);
		}
	}

	/** Вставки сохраняют переносы, экранирование и независимые подписи одного объекта. */
	public function testPlainText(): void
	{
		$model = new Services();
		$model->notebook = "<b>\n{{inventory:service:6}} и {{inventory:service:6|<i>&}}";
		$html = (new TextType())->renderOutput(Yii::$app->view, $model, 'notebook', ['outerClass'=>'demo']);
		$this->assertStringContainsString('<div class="demo">&lt;b&gt;<br', $html);
		$this->assertStringContainsString('>Маршрутизация</span>', $html);
		$this->assertStringContainsString('>&lt;i&gt;&amp;</span>', $html);
		$this->assertSame(2, substr_count($html, '<a '));
	}

	/** Markdown сохраняет оформление вокруг ссылки и не разбивает подпись в таблице по вертикальной черте. */
	public function testMarkdown(): void
	{
		$model = new \app\models\Networks();
		$model->notepad = "**{{inventory:service:6}}**\n\n| Сервис |\n| --- |\n| {{inventory:service:6|<b>&_DNS_}} |";
		$html = (new TextType())->renderOutput(Yii::$app->view, $model, 'notepad');
		$this->assertStringContainsString('<strong><a ', $html);
		$this->assertStringContainsString('<td><a ', $html);
		$this->assertStringContainsString('>&lt;b&gt;&amp;_DNS_</span>', $html);
		$this->assertSame(2, substr_count($html, '/services/view?id=6'));
	}

	/** Одна и та же запись в коде, атрибуте и существующей ссылке не создаёт вложенных ссылок. */
	public function testMarkdownExclusions(): void
	{
		$link = '{{inventory:service:6}}';
		$source = "`$link`\n\n~~~\n$link\n~~~\n\n[$link](/docs)\n\n<span title=\"$link\">$link</span>";
		$html = InventoryLinkHelper::renderText($source, markdown: true);
		$this->assertStringContainsString('<code>'.$link.'</code>', $html);
		$this->assertStringContainsString('<pre><code>'.$link, $html);
		$this->assertStringContainsString('<a href="/docs">'.$link.'</a>', $html);
		$this->assertStringContainsString('<span title="'.$link.'"><a ', $html);
		$this->assertSame(1, substr_count($html, '/services/view?id=6'));
	}

	/** Списки, карточки и ошибочные ссылки остаются обычным текстом. */
	public function testUnresolved(): void
	{
		$text = '{{inventory:service:6:support}} {{inventory:tech:}} {{inventory:unknown:1}} '
			.'{{inventory:comp:missing-domain.invalid}} {{inventory:service:99999999|<нет>}}';
		$this->assertSame(Yii::$app->formatter->asNtext($text), InventoryLinkHelper::renderText($text));
	}

	/** Гость не узнаёт имя сервиса, если просмотр требует входа. */
	public function testRestricted(): void
	{
		$before = Yii::$app->params['authorizedView'];
		try {
			Yii::$app->params['authorizedView'] = true;
			$text = '{{inventory:service:6}}';
			$this->assertSame($text, InventoryLinkHelper::renderText($text));
		} finally {
			// Тесты разделяют настройки приложения.
			Yii::$app->params['authorizedView'] = $before;
		}
	}
}
