<?php

namespace app\components\softHub;

use DomainException;
use GuzzleHttp\Client;
use RuntimeException;
use Yii;

/** Общий HTTPS-транспорт хаба. Не передаёт секрет или тело запроса в исключениях. */
final class HubTransport
{
	/** GET при отсутствии тела, иначе POST. Отключены перенаправления на другие серверы. */
	public static function request(string $route, ?array $payload = null, ?Client $client = null): array
	{
		$base = rtrim(Yii::$app->params['soft.hub.url'] ?? '', '/');
		$token = Yii::$app->params['soft.hub.token'] ?? '';
		$url = parse_url($base);
		if (!preg_match('/^soft-hub-[a-z-]+$/D', $route) || !preg_match('/^[a-z0-9._~-]{32,256}$/iD', $token)
			|| ($url['scheme'] ?? '') !== 'https' || empty($url['host']) || isset($url['user'])
			|| isset($url['fragment']) || isset($url['query']) || !filter_var($base, FILTER_VALIDATE_URL)) {
			throw new DomainException('Проверьте HTTPS-адрес API и ключ хаба.');
		}
		$options = [
			'headers'=>['Accept'=>'application/json','Authorization'=>'Bearer '.$token],
			'allow_redirects'=>false, 'http_errors'=>false, 'verify'=>true,
			'connect_timeout'=>5, 'timeout'=>30, 'read_timeout'=>10, 'stream'=>true,
		];
		if ($payload !== null) {
			$options['headers']['Content-Type'] = 'application/json';
			$options['body'] = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
		}
		$status = 0;
		try {
			$until = microtime(true) + 30;
			$response = ($client ?? new Client())->request($payload === null ? 'GET' : 'POST', $base.'/'.$route, $options);
			$status = $response->getStatusCode();
			if ($status !== 200 || !str_starts_with(strtolower($response->getHeaderLine('Content-Type')), 'application/json')) {
				throw new RuntimeException();
			}
			$body = $response->getBody();
			$json = '';
			while (!$body->eof()) {
				$chunk = $body->read(65536);
				if (($chunk === '' && !$body->eof()) || microtime(true) > $until || strlen($json) + strlen($chunk) > 67108864) {
					throw new RuntimeException();
				}
				$json .= $chunk;
			}
			$data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
			if (is_array($data)) return $data;
		} catch (\Throwable) {
			// В исключении Guzzle может быть ответ сервера. Не сохраняем его даже в previous.
		}
		throw new RuntimeException($status ? "Хаб не подтвердил запрос (HTTP $status)." : 'Нет связи с хабом.');
	}
}
