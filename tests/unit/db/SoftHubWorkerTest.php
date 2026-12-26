<?php

namespace tests\unit\db;

use app\components\llm\{CompatibleProvider,LlmClient,LlmProviderInterface};
use app\components\softHub\{Identity,Observations,Recognition,RecognitionCheck,RecognitionWorker};
use Codeception\Test\Unit;
use DomainException;
use GuzzleHttp\{Client, HandlerStack, Middleware};
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Yii;
use yii\db\Query;
use yii\mutex\MysqlMutex;

/** Все ответы приходят из имитации транспорта. Ни один тест не требует работающей модели. */
final class SoftHubWorkerTest extends Unit
{
	private array $params;
	private $transaction;
	private string $source;

	protected function _before(): void
	{
		$this->params = Yii::$app->params;
		Yii::$app->params['soft.hub.worker'] = ['enabled'=>true,'batch'=>2];
		$db = Yii::$app->db;
		$this->transaction = $db->beginTransaction();
		Identity::initialize($db,'hub');
		$this->source = Identity::generate();
		RecognitionCheck::reset();
	}

	protected function _after(): void
	{
		$this->transaction->rollBack();
		Yii::$app->params = $this->params;
		RecognitionCheck::reset();
	}

	private function push(string $name = 'Pyxoria', string $publisher = 'DemoLab'): void
	{
		Observations::receive(Yii::$app->db,$this->source,['id'=>1,'observations'=>[
			compact('name','publisher') + ['version'=>'1.0','count'=>3],
			compact('name','publisher') + ['version'=>null,'count'=>1],
		]]);
	}

	private function job(): array
	{
		return (new Query())->from('soft_hub_jobs')->one();
	}

	private function provider(): LlmProviderInterface
	{
		return new class implements LlmProviderInterface {
			public array $calls = [];
			public bool $review = false;
			public bool $failure = false;
			public bool $extend = false;
			public string $vendor = 'DemoLab';
			public ?\Closure $afterPrompt = null;

			/** Имитация включённого сервиса. */
			public static function available(): bool { return true; }

			/** Предлагает точное правило для известного производителя. */
			public function prompt(string $user, string $system): ?string
			{
				$input = json_decode($user,true,32,JSON_THROW_ON_ERROR);
				$this->calls[] = [$input,$system];
				if ($this->failure) throw new DomainException('timeout');
				if ($this->afterPrompt) ($this->afterPrompt)();
				return json_encode([
					'action'=>$this->extend ? 'extend' : 'create',
					'candidate_uuid'=>$this->extend ? $input['candidates'][0]['uuid'] : null,
					'attributes'=>['descr'=>$this->extend ? 'Reader' : $input['name'],
						'manufacturer'=>$this->vendor,'comment'=>'Конвертер файлов'],
					'rules'=>[$input['exact']], 'review'=>$this->review, 'explanation'=>'Совпадает точное имя.',
				], JSON_THROW_ON_ERROR);
			}
		};
	}

	/** Две версии, одна подсказка, одно утверждение, без повторных вызовов. */
	public function testAutomaticRecognition(): void
	{
		$this->push();
		$mock = $this->provider();
		$worker = new RecognitionWorker(Yii::$app->db, new LlmClient($mock));
		$this->assertSame(1,$worker->run());
		$this->assertSame('done',$this->job()['state'],$this->job()['note']);
		$this->assertSame('approved',$this->job()['stage']);
		$this->assertSame(0,$worker->run());
		$this->assertCount(1,$mock->calls);
		$this->assertCount(2,$mock->calls[0][0]['versions']);
		$this->assertArrayNotHasKey('source_uuid',$mock->calls[0][0]);
		$this->assertSame(1,(int)(new Query())->from('soft')->where(['items'=>'^Pyxoria$'])->count());
		$this->assertSame(2,(int)(new Query())->from('soft_hub_observations')->where(['known'=>1])->count());
	}

	/** Механический кандидат передаётся по UUID, прежний отпечаток и описание не затираются. */
	public function testExtension(): void
	{
		$links = static fn()=>(new Query())->from('soft_in_lists')->orderBy('id')->all();
		$original = $links();
		$this->push('Alternate Reader');
		$mock = $this->provider();
		$mock->extend = true;
		$worker = new RecognitionWorker(Yii::$app->db, new LlmClient($mock));
		$worker->run();
		$this->assertSame('done',$this->job()['state'],$this->job()['note']);
		$this->assertNotEmpty($mock->calls[0][0]['candidates'][0]['uuid']);
		$reader = (new Query())->from('soft')->where(['id'=>9400])->one();
		$this->assertStringContainsString('DemoLab Reader',$reader['items']);
		$this->assertStringContainsString('^Alternate Reader$',$reader['items']);
		$this->assertNotSame('Конвертер файлов',$reader['comment']);
		$this->assertSame($original,$links());
	}

	/** Сомнение, отклонение, расширенный профиль и ручное утверждение с контролем версии. */
	public function testReview(): void
	{
		$this->push();
		$mock = $this->provider();
		$mock->review = true;
		$worker = new RecognitionWorker(Yii::$app->db, new LlmClient($mock));
		$worker->run();
		$job = $this->job();
		$this->assertSame('review',$job['state']);
		$worker->decide($job['job_hash'],$job['version'],'reject','operator','Нужны подробности');
		$this->assertSame('extended',$this->job()['profile']);
		$worker->run();
		$this->assertCount(2,$mock->calls);
		$this->assertStringContainsString('licenseUrl',$mock->calls[1][1]);
		$job = $this->job();
		$this->assertStringContainsString('Нужны подробности',$job['history']);
		$worker->decide($job['job_hash'],$job['version'],'approve','operator','Проверено');
		$this->assertSame('done',$this->job()['state']);
		$this->expectException(DomainException::class);
		$worker->decide($job['job_hash'],$job['version'],'approve','operator','Повтор');
	}

	/** Новый производитель и слово издателя создаются только после ревью. */
	public function testStructuralReview(): void
	{
		$this->push('Pyxoria','Lab 420');
		$mock = $this->provider();
		$mock->vendor = 'Lab 420';
		$worker = new RecognitionWorker(Yii::$app->db, new LlmClient($mock));
		$worker->run();
		$job = $this->job();
		$this->assertSame('review',$job['state']);
		$q = (new Query())->from('manufacturers')->where(['name'=>'Lab 420']);
		$this->assertFalse($q->exists());
		$worker->decide($job['job_hash'],$job['version'],'approve','operator','Новый издатель проверен');
		$this->assertTrue($q->exists());
		$this->assertTrue(Observations::known(['name'=>'Pyxoria','publisher'=>'Lab 420','version'=>null]));
	}

	/** Сбой и прерванная запись не перезапускаются самопроизвольно. */
	public function testInterruptedJob(): void
	{
		$this->push();
		$db = Yii::$app->db;
		$mock = $this->provider();
		$mock->failure = true;
		$worker = new RecognitionWorker($db, new LlmClient($mock));
		$worker->run();
		$this->assertSame('failed',$this->job()['state']);
		$this->assertSame(0,$worker->run());
		$db->createCommand()->update('soft_hub_jobs',['state'=>'running'])->execute();
		$this->assertSame(0,$worker->run());
		$job = $this->job();
		$this->assertSame('interrupted',$job['stage']);
		$worker->decide($job['job_hash'],$job['version'],'retry','operator','Повтор вручную');
		$mock->failure = false;
		$this->assertSame(1,$worker->run());
		$this->assertSame('done',$this->job()['state'],$this->job()['note']);
		$this->assertEquals(2,$this->job()['attempts']);
	}

	/** Вторая сессия удерживает mutex. Форма не ждёт очередь и не пишет в каталог. */
	public function testBusyAndInteractive(): void
	{
		$db = Yii::$app->db;
		$other = clone $db;
		$mutex = new MysqlMutex(['db'=>$other,'autoRelease'=>false]);
		$this->assertTrue($mutex->acquire(RecognitionWorker::LOCK));
		try {
			$client = new LlmClient($this->provider());
			$this->assertNull((new RecognitionWorker($db,$client))->run());
			$service = new Recognition($db,$client);
			$reply = $service->interactive('Pyxoria',9400);
			$this->assertSame('^Pyxoria$',$reply['data']['items']);
			$this->assertFalse((new Query())->from('soft_hub_jobs')->exists());
			$this->assertFalse((new Query())->from('soft')->where(['descr'=>'Pyxoria'])->exists());
		} finally {
			$mutex->release(RecognitionWorker::LOCK);
			$other->close();
		}
	}

	/** Неполные, расширенные посторонними полями и ссылающиеся на чужой UUID ответы отвергаются. */
	public function testInvalidResults(): void
	{
		$service = new Recognition(Yii::$app->db,new LlmClient($this->provider()));
		$result = $service->interactive('Pyxoria',9400)['result'];
		$altered = $result;
		unset($altered['attributes']['manufacturer']);
		$unknown = array_replace($result,['action'=>'extend','candidate_uuid'=>Identity::generate()]);
		$script = $result;
		$script['attributes']['links'] = 'javascript:alert(1)';
		foreach ([$altered,$unknown,$script,$result+['sql'=>'x'],array_replace($result,['review'=>'false'])] as $answer) {
			try {
				Recognition::validate($answer,[['uuid'=>Identity::generate()]]);
				$this->fail('Некорректный ответ принят.');
			} catch (DomainException $e) {
				$this->assertNotEmpty($e->getMessage());
			}
		}
	}

	/** Изменение в другой вкладке во время генерации делает подсказку устаревшей. */
	public function testStaleForm(): void
	{
		$mock = $this->provider();
		$mock->afterPrompt = static fn()=>Yii::$app->db->createCommand()->update('soft',['comment'=>'изменено'],['id'=>9400])->execute();
		$service = new Recognition(Yii::$app->db,new LlmClient($mock));
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('изменились');
		$service->interactive('Reader',9400,9400);
	}

	/** Новая карточка-кандидат во время запроса исключает неявное создание дубля. */
	public function testCandidateChanged(): void
	{
		$this->push();
		$mock = $this->provider();
		$mock->afterPrompt = static fn()=>Yii::$app->db->createCommand()->update('soft',['descr'=>'Pyxoria'],['id'=>9400])->execute();
		(new RecognitionWorker(Yii::$app->db,new LlmClient($mock)))->run();
		$this->assertSame('review',$this->job()['state']);
		$this->assertStringContainsString('Кандидаты изменились',$this->job()['note']);
		$this->assertFalse((new Query())->from('soft')->where(['items'=>'^Pyxoria$'])->exists());
	}

	/** Точная маска неверно захватила одноимённый пакет с версией от другого издателя. */
	public function testFalsePositiveRollsBack(): void
	{
		$this->push();
		$db = Yii::$app->db;
		$db->createCommand()->update('comps',['raw_soft'=>json_encode([
			'name'=>'Pyxoria','version'=>'2','publisher'=>'Other Publisher',
		])],['id'=>9400])->execute();
		(new RecognitionWorker($db,new LlmClient($this->provider())))->run();
		$this->assertSame('review',$this->job()['state'],$this->job()['note']);
		$this->assertStringContainsString('другого издателя',$this->job()['note']);
		$this->assertFalse((new Query())->from('soft')->where(['items'=>'^Pyxoria$'])->exists());
		$this->assertFalse((new Query())->from('soft_hub_observations')->where(['known'=>1])->exists());
	}

	/** Автономный режим использует локальные отпечатки, соблюдает фильтр и ставит ОС на пересканирование. */
	public function testStandalone(): void
	{
		$db = Yii::$app->db;
		$filter = tempnam(Yii::getAlias('@runtime'),'hub-filter-');
		try {
			file_put_contents($filter,"^HiddenApp$\n");
			Yii::$app->params['soft.export_filter'] = $filter;
			$db->createCommand()->update('soft_hub_installations',['hub_uuid'=>null],['id'=>1])->execute();
			$db->createCommand()->update('comps',['raw_soft'=>null])->execute();
			$db->createCommand()->update('comps',['raw_soft'=>
				'{"name":"HiddenApp","publisher":"DemoLab"},{"name":"Pyxoria","publisher":"DemoLab"}'],['id'=>9400])->execute();
			$mock = $this->provider();
			$worker = new RecognitionWorker($db,new LlmClient($mock));
			$this->assertSame(1,$worker->run());
			$this->assertSame('done',$this->job()['state'],$this->job()['note']);
			$this->assertSame('Pyxoria',$mock->calls[0][0]['name']);
			$this->assertTrue((new Query())->from('comps_rescan_queue')->where(['comps_id'=>9400,'soft_id'=>null])->exists());
			$this->assertSame(0,$worker->run());
			$this->assertFalse((new Query())->from('soft_hub_observations')->exists());
		} finally {
			unlink($filter);
		}
	}

	/** Отклонение обоих профилей оставляет ручное решение и удерживает очередь от новых расходов. */
	public function testEscalationStops(): void
	{
		$this->push();
		$mock = $this->provider();
		$mock->review = true;
		$worker = new RecognitionWorker(Yii::$app->db,new LlmClient($mock));
		foreach (['basic','extended'] as $profile) {
			$this->assertSame(1,$worker->run());
			$job = $this->job();
			$this->assertSame($profile,$job['profile']);
			$worker->decide($job['job_hash'],$job['version'],'reject','operator','Не подтверждается');
		}
		$this->assertSame('manual',$this->job()['stage']);
		$this->assertSame(0,$worker->run());
		$this->assertCount(2,$mock->calls);
	}

	/** Локальный URL, профиль и лимиты через Guzzle MockHandler, без подключения к сети. */
	public function testLocalProvider(): void
	{
		Yii::$app->params['llm.compatible'] = [
			'url'=>'http://127.0.0.1:8080/v1/chat/completions','model'=>'local','key'=>'mock',
			'profiles'=>['extended'=>['model'=>'local2','maxTokens'=>420,'timeout'=>9,'json'=>true]],
		];
		$stack = HandlerStack::create(new MockHandler([new Response(200,[],json_encode([
			'choices'=>[['message'=>['content'=>'{"ok":true}']]],
		]))]));
		$history = [];
		$stack->push(Middleware::history($history));
		$provider = new CompatibleProvider('extended',new Client(['handler'=>$stack]));
		$this->assertSame(['ok'=>true],(new LlmClient($provider))->json(['name'=>'x'],'system'));
		$call = $history[0];
		$this->assertSame('127.0.0.1',$call['request']->getUri()->getHost());
		$this->assertSame('Bearer mock',$call['request']->getHeaderLine('Authorization'));
		$this->assertSame(9,$call['options']['timeout']);
		$this->assertFalse($call['options']['allow_redirects']);
		$body = json_decode((string)$call['request']->getBody(),true);
		$this->assertSame('local2',$body['model']);
		$this->assertSame(420,$body['max_tokens']);
		Yii::$app->params['llm.openai.key'] = 'mock';
		Yii::$app->params['llm.compatible'] = [];
		$this->assertFalse(LlmClient::available());
		$this->expectException(DomainException::class);
		new LlmClient();
	}
}
