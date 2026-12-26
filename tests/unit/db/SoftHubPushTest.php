<?php

namespace tests\unit\db;

use app\components\softHub\{Catalog, HubPush, HubTransport, Identity, Observations};
use app\modules\api\controllers\SoftHubObservationsController;
use Codeception\Test\Unit;
use DomainException;
use GuzzleHttp\{Client, HandlerStack, Middleware};
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response as MockResponse;
use RuntimeException;
use Yii;
use yii\db\Query;
use yii\web\{Request, Response};

/** Проверка HTTP-action, состояния доставки и воспроизведения без выхода в сеть. */
final class SoftHubPushTest extends Unit
{
	private const UNKNOWN = ['name'=>'HubPushTest', 'publisher'=>'', 'version'=>null, 'count'=>1];

	/** Мнимый HTTP-транспорт. Не передаём ключ и тело запроса по Location или в тексте ошибки. */
	public function testTransport(): void
	{
		$app = Yii::$app;
		$params = $app->params;
		$token = bin2hex(random_bytes(32));
		$history = [];
		$stack = HandlerStack::create(new MockHandler([
			new MockResponse(200, ['Content-Type'=>'application/json; charset=utf-8'], '{"id":1}'),
			new MockResponse(302, ['Location'=>'https://other.invalid/api'], 'private-response'),
			new MockResponse(200, ['Content-Type'=>'application/json'], '{"number":5}'),
		]));
		$stack->push(Middleware::history($history));
		$client = new Client(['handler'=>$stack]);
		try {
			$app->params['soft.hub.url'] = 'https://hub.invalid/api/';
			$app->params['soft.hub.token'] = $token;
			$batch = ['id'=>1,'observations'=>[self::UNKNOWN]];
			$this->assertSame(['id'=>1], HubTransport::request('soft-hub-observations', $batch, $client));
			$request = $history[0]['request'];
			$this->assertSame('POST', $request->getMethod());
			$this->assertSame('https://hub.invalid/api/soft-hub-observations', (string)$request->getUri());
			$this->assertSame('Bearer '.$token, $request->getHeaderLine('Authorization'));
			$this->assertSame($batch, json_decode((string)$request->getBody(), true));
			$this->assertTrue($history[0]['options']['verify']);
			$this->assertFalse($history[0]['options']['allow_redirects']);
			try {
				HubTransport::request('soft-hub-observations', $batch, $client);
				$this->fail('Следование по Location запрещено.');
			} catch (RuntimeException $error) {
				$this->assertStringContainsString('302', $error->getMessage());
				$this->assertStringNotContainsString('private-response', $error->getMessage());
				$this->assertStringNotContainsString($token, $error->getMessage());
			}
			$this->assertSame(['number'=>5], HubTransport::request('soft-hub-release', null, $client));
			$this->assertSame('GET', $history[2]['request']->getMethod());
			$this->assertCount(3, $history);
		} finally {
			$app->params = $params;
		}
	}

	/** Две версии, отсутствие версии, повтор на той же ОС, фильтр и уже известный продукт. */
	public function testLocalPrivacy(): void
	{
		$cards = [
			['name'=>'HubPushTest', 'publisher'=>'Lab', 'version'=>' 01.00 ', 'hosts'=>['SECRET-PC']],
			['name'=>'HubPushTest', 'publisher'=>'Lab', 'version'=>'0'],
			['name'=>'HubPushTest', 'publisher'=>'Lab'],
			['name'=>'HubPushTest', 'publisher'=>'Lab', 'version'=>'0'],
			['name'=>'Other', 'publisher'=>'Secret developer'],
			['name'=>'Top secret', 'publisher'=>'Lab'],
			['name'=>'Other', 'publisher'=>'Lab', 'version'=>'Secret version'],
			['name'=>'DemoLab Reader', 'publisher'=>'DemoLab', 'version'=>'2.1'],
		];
		$raw = implode(',', array_map('json_encode', $cards));
		$rows = Observations::unknown([$raw,$raw], ['secret']);
		$this->assertCount(3, $rows);
		$this->assertEqualsCanonicalizing([' 01.00 ','0',null], array_column($rows, 'version'));
		foreach ($rows as $row) {
			$this->assertSame(['name','publisher','version','count'], array_keys($row));
			$this->assertSame(2, $row['count']);
		}
		$this->assertStringNotContainsString('secret', strtolower(json_encode($rows)));
	}

	/** Устаревший номер не меняет более новые ключи, отсутствие в пачке ничего не удаляет. */
	public function testAbsoluteValuesAndReplay(): void
	{
		$db = Yii::$app->db;
		$tx = $db->beginTransaction();
		try {
			Identity::initialize($db, 'hub');
			$source = Identity::generate();
			$first = ['id'=>1,'observations'=>[
				self::UNKNOWN, ['version'=>'2'] + self::UNKNOWN,
				['name'=>'DemoLab Reader','publisher'=>'DemoLab','version'=>'2.1','count'=>3],
			]];
			$ack = Observations::receive($db, $source, $first);
			$this->assertSame($ack, Observations::receive($db, $source, $first));
			Observations::receive($db, $source, ['id'=>3,'observations'=>[['count'=>4]+self::UNKNOWN]]);
			Observations::receive($db, $source, ['id'=>2,'observations'=>[['count'=>9]+self::UNKNOWN]]);
			$this->assertSame($ack, Observations::receive($db, $source, $first));
			Observations::receive($db, Identity::generate(), $first);
			$query = (new Query())->from('soft_hub_observations')->where(['source_uuid'=>$source]);
			$this->assertSame(3, (int)$query->count('*', $db));
			$this->assertSame(1, (int)(clone $query)->andWhere(['known'=>1])->count('*', $db));
			$this->assertSame(4, (int)(clone $query)->select('count')->andWhere(['version'=>null])->scalar($db));
			$this->assertSame(1, (int)(clone $query)->select('count')->andWhere(['version'=>'2'])->scalar($db));
			$this->assertSame(6, (int)(new Query())->from('soft_hub_observations')->count('*', $db));
			$this->assertSame(4, (int)(new Query())->from('soft_hub_batches')->count('*', $db));
			$this->expectException(DomainException::class);
			Observations::receive($db, $source, ['id'=>1,'observations'=>[self::UNKNOWN]]);
		} finally {
			$tx->rollBack();
		}
	}

	/** Неподтверждённая пачка переживает обрыв. Результат с чужим UUID не продвигает позицию. */
	public function testDeliveryAndOptIn(): void
	{
		$app = Yii::$app;
		$db = $app->db;
		$params = $app->params;
		$tx = $db->beginTransaction();
		$filter = tempnam(Yii::getAlias('@runtime'), 'hub-push-');
		try {
			$client = Identity::initialize($db, 'client', Identity::generate());
			$db->createCommand()->update('soft_hub_installations', ['revision'=>Catalog::hash('test')], ['id'=>1])->execute();
			$db->createCommand()->update('comps', ['raw_soft'=>json_encode(self::UNKNOWN)], ['id'=>9400])->execute();
			$app->params['soft.export_filter'] = $filter;
			$fail = static fn()=>throw new RuntimeException('connection lost');
			foreach ([false,true] as $enabled) {
				$app->params['soft.hub.push'] = $enabled;
				try {
					HubPush::send($db, $fail);
					$this->fail('Без разрешения или фильтра обращение к транспорту запрещено.');
				} catch (DomainException) {
					$this->assertFalse((new Query())->from('soft_hub_push')->exists($db));
				}
			}
			file_put_contents($filter, "# Тест\n^(?!HubPushTest)\n");
			try {
				HubPush::send($db, $fail);
				$this->fail('Нужен отказ транспорта.');
			} catch (RuntimeException $error) {
				$this->assertSame('connection lost', $error->getMessage());
			}
			$state = (new Query())->from('soft_hub_push');
			$sent = (new Query())->from('soft_hub_sent');
			$pending = ['id'=>1, 'observations'=>[self::UNKNOWN]];
			$this->assertSame($pending, json_decode($state->one($db)['pending'], true));
			$status = HubPush::status($db);
			$this->assertSame('transport', $status['batch']['last_error']);
			$this->assertSame(1, $status['pending_rows']);
			$this->assertSame(1, $status['changed_keys']);
			$this->assertStringNotContainsString('HubPushTest', json_encode($status));
			$this->assertFalse($sent->exists($db));
			$ack = static fn($batch)=>[
				'id'=>$batch['id'], 'digest'=>Catalog::hash($batch),
				'source_uuid'=>$client['uuid'], 'hub_uuid'=>$client['hub_uuid'],
			];
			try {
				HubPush::send($db, static fn($batch)=>['source_uuid'=>Identity::generate()]+$ack($batch));
				$this->fail('Принято подтверждение чужого клиента.');
			} catch (DomainException) {
				$this->assertFalse($sent->exists($db));
			}
			$this->assertSame(1, HubPush::send($db, function ($batch) use ($pending,$ack) {
				$this->assertSame($pending, $batch);
				return $ack($batch);
			}));
			$this->assertNull($state->one($db)['pending']);
			$this->assertSame(0, HubPush::status($db)['changed_keys']);
			$this->assertSame(0, HubPush::send($db, $fail));
			$db->createCommand()->update('comps', ['raw_soft'=>json_encode(self::UNKNOWN)], ['id'=>9401])->execute();
			$this->assertSame(1, HubPush::send($db, $ack));
			$this->assertSame(2, (int)$sent->one($db)['count']);
			$this->assertSame(2, (int)$state->one($db)['batch_id']);
			$db->createCommand()->update('comps', ['raw_soft'=>null], ['id'=>9401])->execute();
			try {
				HubPush::send($db, $fail);
				$this->fail('Проверка повтора после изменения фильтра.');
			} catch (RuntimeException $error) {
				$this->assertSame('connection lost', $error->getMessage());
			}
			file_put_contents($filter, "\xEF\xBB\xBF.*\n");
			$this->assertSame(0, HubPush::send($db, $fail));
			$this->assertNull($state->one($db)['pending']);
			$this->assertSame(2, (int)$sent->one($db)['count']);
		} finally {
			$tx->rollBack();
			$app->params = $params;
			unlink($filter);
		}
	}

	/** Контроллер с имитацией HTTPS-запроса, без выдачи общих прав редактирования. */
	public function testApiAuthorizationAndSchema(): void
	{
		$app = Yii::$app;
		$db = $app->db;
		$params = $app->params;
		$oldRequest = $app->request;
		$oldResponse = $app->response;
		$targets = $app->log->targets;
		$tx = $db->beginTransaction();
		try {
			Identity::initialize($db, 'hub');
			$source = Identity::generate();
			$token = bin2hex(random_bytes(32));
			$peer = ['sha256'=>hash('sha256', $token),'allow'=>['observations']];
			$app->params['soft.hub.peers'] = [$source=>$peer];
			$app->params['useRBAC'] = false;
			$app->log->targets = [];
			$request = new class extends Request {
				/** Имитация HTTP-метода для теста без сервера. */
				public function getMethod(): string { return 'POST'; }
				/** Тестовый запрос через доверенный транспорт. */
				public function getIsSecureConnection(): bool { return true; }
				/** Принимаем только JSON. */
				public function getContentType(): string { return 'application/json'; }
			};
			$app->set('request', $request);
			$app->set('response', new Response());
			$controller = new SoftHubObservationsController('soft-hub-observations', $app);
			$batch = ['id'=>1,'observations'=>[self::UNKNOWN]];
			$request->setRawBody(json_encode($batch));
			$request->headers->remove('Authorization');
			$this->assertSame(['error'=>401], $controller->actionCreate());
			$request->headers->set('Authorization', 'Bearer '.bin2hex(random_bytes(32)));
			$this->assertSame(['error'=>401], $controller->actionCreate());
			$request->headers->set('Authorization', 'Bearer '.$token);
			$app->params['soft.hub.peers'][$source]['allow'] = ['pull'];
			$this->assertSame(['error'=>403], $controller->actionCreate());
			$app->params['soft.hub.peers'][$source] = $peer;
			foreach ([
				$batch + ['source_uuid'=>Identity::generate()],
				['id'=>1, 'observations'=>[self::UNKNOWN+['hosts'=>['private']]]],
				['id'=>1, 'observations'=>[array_diff_key(self::UNKNOWN, ['version'=>null])]],
				['id'=>1, 'observations'=>[['count'=>-1]+self::UNKNOWN]],
				['id'=>1, 'observations'=>[self::UNKNOWN,self::UNKNOWN]],
				['id'=>1, 'observations'=>array_fill(0, 101, self::UNKNOWN)],
			] as $bad) {
				$request->setRawBody(json_encode($bad));
				$this->assertSame(['error'=>400], $controller->actionCreate());
			}
			$request->setRawBody(str_repeat(' ', Observations::MAX_BYTES+1));
			$this->assertSame(['error'=>413], $controller->actionCreate());
			$query = (new Query())->from('soft_hub_observations');
			$this->assertFalse($query->exists($db));
			$request->setRawBody(json_encode($batch));
			$ack = $controller->actionCreate();
			$this->assertSame($source, $ack['source_uuid']);
			$app->params['useRBAC'] = true;
			$this->assertSame($ack, $controller->actionCreate());
			$this->assertSame(1, (int)$query->count('*', $db));
			// Если между записью и запросом сменилась минута, повторяем в следующем окне.
			do {
				$minute = intdiv(time(), 60);
				$db->createCommand()->update('soft_hub_rates', ['minute'=>$minute,'requests'=>60], ['source_uuid'=>$source])->execute();
				$limited = $controller->actionCreate();
			} while ($minute !== intdiv(time(), 60));
			$this->assertSame(['error'=>429], $limited);
		} finally {
			$tx->rollBack();
			$app->params = $params;
			$app->log->targets = $targets;
			$app->set('request', $oldRequest);
			$app->set('response', $oldResponse);
		}
	}
}
