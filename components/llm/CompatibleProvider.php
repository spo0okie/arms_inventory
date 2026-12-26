<?php

namespace app\components\llm;

use DomainException;
use GuzzleHttp\{Client, ClientInterface};
use Yii;

/** Явный полный URL chat/completions. Не использует ключи и прокси других провайдеров. */
final class CompatibleProvider implements LlmProviderInterface
{
	private array $config;
	private ClientInterface $http;

	/** Настройка адреса и модели обязательна даже при отсутствии авторизации. */
	public static function available(): bool
	{
		$options = Yii::$app->params['llm.compatible'] ?? [];
		return !empty($options['url']) && !empty($options['model']);
	}

	/** Профиль меняет модель и ограничения, но не адрес и не учётные данные. */
	public function __construct(string $profile = 'basic', ?ClientInterface $http = null)
	{
		$options = Yii::$app->params['llm.compatible'] ?? [];
		$url = $options['url'] ?? '';
		if (!self::available() || !filter_var($url, FILTER_VALIDATE_URL)
			|| !in_array(parse_url($url, PHP_URL_SCHEME), ['http','https'], true)
			|| parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_FRAGMENT) !== null) {
			throw new DomainException('Укажите URL и модель OpenAI-совместимого сервиса.');
		}
		$overrides = array_intersect_key($options['profiles'][$profile] ?? [],
			array_flip(['model','maxTokens','timeout','json','search']));
		$this->config = $overrides + $options;
		$this->http = $http ?? new Client();
	}

	/** Ограниченное время одного HTTP-запроса, без повторов и перенаправлений. */
	public static function timeout(string $profile): int
	{
		$config = Yii::$app->params['llm.compatible'] ?? [];
		return max(1, min(180, (int)($config['profiles'][$profile]['timeout'] ?? $config['timeout'] ?? 30)));
	}

	/** Получает текст первого ответа. Поиск и JSON включаются только при поддержке сервером. */
	public function prompt(string $user, string $system): ?string
	{
		$config = $this->config;
		$headers = ['Accept'=>'application/json'];
		if (!empty($config['key'])) $headers['Authorization'] = 'Bearer '.$config['key'];
		$payload = [
			'model'=>$config['model'],
			'max_tokens'=>max(64, min(16384, (int)($config['maxTokens'] ?? 1500))),
			'messages'=>[['role'=>'system','content'=>$system], ['role'=>'user','content'=>$user]],
		];
		if (!empty($config['json'])) $payload['response_format'] = ['type'=>'json_object'];
		if (!empty($config['search'])) $payload['web_search_options'] = new \stdClass();
		$timeout = max(1, min(180, (int)($config['timeout'] ?? 30)));
		$response = $this->http->request('POST', $config['url'], [
			'headers'=>$headers, 'json'=>$payload, 'proxy'=>$config['proxy'] ?? '',
			'allow_redirects'=>false, 'connect_timeout'=>min(10, $timeout), 'timeout'=>$timeout,
		]);
		if ($response->getStatusCode() !== 200) throw new DomainException('Сервис ИИ не вернул ответ.');
		$data = json_decode((string)$response->getBody(), true, 32, JSON_THROW_ON_ERROR);
		return $data['choices'][0]['message']['content'] ?? null;
	}
}
