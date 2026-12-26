<?php

namespace app\components\llm;

use DomainException;
use Yii;

class LlmClient
{
	private LlmProviderInterface $provider;
	
	/**
	 * Возвращает true, если LLM доступны для использования
	 * @return boolean
	 */
	public static function available(): bool
	{
		if (array_key_exists('llm.compatible', Yii::$app->params)) return CompatibleProvider::available();
		return OpenAiProvider::available()
			|| GigaChatProvider::available();
	}
	
	/** Явный совместимый endpoint исключает неявное переключение на облако. */
	public function __construct(?LlmProviderInterface $provider = null, string $profile = 'basic')
	{
		if ($provider) {
			$this->provider = $provider;
		} elseif (array_key_exists('llm.compatible', Yii::$app->params)) {
			$this->provider = new CompatibleProvider($profile);
		} elseif (OpenAiProvider::available()) {
			$this->provider = new OpenAiProvider();
		} elseif (GigaChatProvider::available()) {
			$this->provider = new GigaChatProvider();
		} else {
			throw new \RuntimeException('No LLM providers available');
		}
	}

	/** Граница ожидания формы учитывает отдельный запрос авторизации GigaChat. */
	public static function timeout(string $profile): int
	{
		if (array_key_exists('llm.compatible', Yii::$app->params)) return CompatibleProvider::timeout($profile);
		return OpenAiProvider::available() ? 30 : 60;
	}

	/** Одиночный запрос. Контракт предметной области дополнительно проверяет вызывающий сервис. */
	public function json(array $input, string $system): array
	{
		$user = json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
		if (strlen($user) > 65536) throw new DomainException('Контекст запроса превышает 64 КиБ.');
		$text = $this->provider->prompt($user, $system);
		if (!$text || strlen($text) > 65536) throw new DomainException('Недопустимый размер ответа ИИ.');
		$result = json_decode(self::stripMarkdownJsonFence($text), true, 12, JSON_THROW_ON_ERROR);
		if (!is_array($result) || array_is_list($result)) throw new DomainException('Ожидался JSON-объект ИИ.');
		return $result;
	}
	
	/**
	 * Убирает markdown-оформление блока с JSON (```json ... ```)
	 * @param string $text
	 * @return string
	 */
	public static function stripMarkdownJsonFence(string $text): string
	{
		$text = trim($text);
		/*
		^```            начало строки + ```
		(?:json)?       необязательное слово "json"
		\s*             перевод строки / пробелы
		(.*?)           сам JSON (ленивый захват)
		\s*				перевод строки / пробелы
		```$            закрывающие ```
		 */
		return preg_replace(
			'/^```(?:json)?\s*(.*?)\s*```$/si',
			'$1',
			$text
		) ?? $text;
	}
	
	/**
	 * Сгенерировать описание программного обеспечения в формате JSON
	 * @param string $name
	 * @return array|null
	 */
	public function generateSoftwareDescription(string $name): ?array
	{
		$prompt = "Продукт для описания: $name";
		$system = <<<'PROMPT'
Ты составляешь русскоязычный справочник ПО для инвентаризации предприятия. Учитывай издателя, версию и редакцию продукта.
Верни только объект JSON со строковыми полями:
{
  "short": "Назначение продукта, до 100 знаков",
  "description": "Для чего и кем используется продукт. Для компонента укажи его роль и основное приложение, если оно известно. До 500 знаков",
  "license": "Название лицензии или модель лицензирования и существенное условие использования в организации, до 140 знаков",
  "licenseUrl": "URL официальных условий именно для этого продукта или пустая строка",
  "links": "URL официальной страницы продукта или документации либо пустая строка"
}
Для свободного ПО указывай конкретную лицензию, если она известна. Для проприетарного укажи применимое условие, например подписку, лицензию на устройство, ограничение личным использованием или поставку с оборудованием.
Бери условия из лицензии проекта или документации правообладателя. Если источник неизвестен или непонятно, к какой редакции относятся условия, оставь license и licenseUrl пустыми. Не придумывай ссылки.
Не указывай цену. Не делай вывод о наличии лицензии у владельца конкретной установки. Не предполагай, как программа попала на компьютер.
PROMPT;
		
		$response = $this->provider->prompt($prompt, $system);
		$data = json_decode(static::stripMarkdownJsonFence($response ?? ''), true);
		if (!is_array($data) || !is_string($data['short'] ?? null) || trim($data['short']) === '') return null;
		foreach (['description', 'license', 'licenseUrl', 'links'] as $field) {
			$data[$field] = is_string($data[$field] ?? null) ? trim($data[$field]) : '';
		}
		// В существующее поле ссылок формы передаём по одному адресу на строку.
		$urls = [];
		foreach (['links', 'licenseUrl'] as $field) {
			$url = $data[$field];
			if (filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['http','https'], true)) {
				$urls[$url] = $url;
			}
		}
		if ($data['license'] === '' || !isset($urls[$data['licenseUrl']])) $data['license'] = 'условия не установлены';
		$data['links'] = implode("\n", $urls);
		return $data;
	}
	
	
	public function generateTechModelDescription(string $type, string $name, string $tpl): string
	{
		$prompt = <<<PROMPT
Заполни краткое техническое описание устройства типа "$type" (модель "$name") по шаблону ниже.

Шаблон:
$tpl

Ответ должен быть в виде текстового блока (plain text) строго по структуре шаблона, без пояснений.
PROMPT;
		$system='Ты — эксперт по инвентаризации IT-оборудования.';
		
		
		return $this->provider->prompt($prompt, $system);
	}
	
}
