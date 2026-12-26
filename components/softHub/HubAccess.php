<?php

namespace app\components\softHub;

use DomainException;
use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\web\{ForbiddenHttpException, HttpException, Response, TooManyRequestsHttpException, UnauthorizedHttpException};

/** Машинные полномочия хаба отделены от пользователей и общей настройки useRBAC. */
final class HubAccess
{
	/** На хабе хранится только хеш случайного ключа. Неоднозначная привязка запрещена. */
	public static function source(string $authorization, string $permission, array $peers): string
	{
		if (!preg_match('/^Bearer ([a-z0-9._~-]{32,256})$/iD', $authorization, $token)) {
			throw new UnauthorizedHttpException();
		}
		$digest = hash('sha256', $token[1]);
		$source = null;
		foreach ($peers as $uuid=>$peer) {
			if (!hash_equals($peer['sha256'] ?? '', $digest)) continue;
			if ($source !== null) throw new ForbiddenHttpException();
			Identity::check($uuid);
			$source = $uuid;
		}
		if ($source === null) throw new UnauthorizedHttpException();
		if (!in_array($permission, $peers[$source]['allow'] ?? [], true)) throw new ForbiddenHttpException();
		return $source;
	}

	private static function charge(string $source, string $scope): void
	{
		$db = Yii::$app->db;
		$minute = intdiv(time(), 60);
		$key = ['source_uuid'=>$source, 'scope'=>$scope];
		// В MySQL присваивания выполняются по порядку. Сначала используем старое окно.
		$db->createCommand()->upsert('soft_hub_rates', $key + ['minute'=>$minute,'requests'=>1], [
			'requests'=>new Expression('IF([[minute]]=:window, [[requests]]+1, 1)', [':window'=>$minute]),
			'minute'=>$minute,
		])->execute();
		$count = (new Query())->select('requests')->from('soft_hub_rates')->where($key)->scalar($db);
		if ($count > 60) throw new TooManyRequestsHttpException();
	}

	/**
	 * Обёртка GET/POST для REST без CRUD. В callback передаём разрешённый UUID и JSON.
	 * Ошибки, параметры SQL, заголовки и тело запроса не должны попадать в ответ и журнал.
	 */
	public static function endpoint(string $permission, callable $handler, int $maxBytes = 1048576, string $method = 'POST'): array
	{
		$app = Yii::$app;
		$request = $app->request;
		$response = $app->response;
		$response->setStatusCode(200);
		$response->format = Response::FORMAT_JSON;
		$response->headers->set('Cache-Control', 'no-store');
		// Yii Debug сохраняет заголовки и тело целиком даже без ошибок.
		foreach ($app->log->targets as $id=>$target) {
			if ($id === 'debug') $target->enabled = false;
			$target->logVars = [];
		}
		$db = $app->db;
		$state = [$db->enableLogging,$db->enableProfiling];
		$db->enableLogging = $db->enableProfiling = false;
		try {
			if (!$request->isSecureConnection) throw new ForbiddenHttpException();
			if ($request->method !== $method) throw new HttpException(405);
			$source = self::source($request->headers->get('Authorization', ''), $permission, $app->params['soft.hub.peers'] ?? []);
			$hub = Identity::installation($db);
			if (!$hub || $hub['hub_uuid'] !== $hub['uuid'] || $hub['uuid'] === $source) throw new ForbiddenHttpException();
			self::charge($source, $permission);

			$payload = [];
			if ($method === 'POST') {
				if (strtolower(trim(explode(';', (string)$request->contentType)[0])) !== 'application/json') {
					throw new HttpException(415);
				}
				if ((int)$request->headers->get('Content-Length') > $maxBytes) throw new HttpException(413);
				$raw = $request->rawBody;
				if (strlen($raw) > $maxBytes) throw new HttpException(413);
				if (!str_starts_with(ltrim($raw), '{')) throw new HttpException(400);
				$payload = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
			}
			return $handler($source, $payload);
		} catch (HttpException $error) {
			$status = $error->statusCode;
		} catch (\JsonException | DomainException) {
			$status = 400;
		} catch (\Throwable) {
			$status = 500;
		} finally {
			[$db->enableLogging,$db->enableProfiling] = $state;
		}
		$response->setStatusCode($status);
		if ($status === 401) $response->headers->set('WWW-Authenticate', 'Bearer');
		return ['error'=>$status];
	}
}
