<?php

namespace tests\unit\db;

use app\components\softHub\{Identity, Merge, Proposal, Publication};
use app\models\Soft;
use Codeception\Test\Unit;
use DomainException;
use Yii;
use yii\db\Query;
use yii\web\{Request, Response};

/** Хаб проверяет базовую публикацию независимо от источника. */
final class SoftHubProposalTest extends Unit
{
	private $tx;
	private array $body;
	private string $peer;

	protected function _before(): void
	{
		$db = Yii::$app->db;
		$this->tx = $db->beginTransaction();
		$hub = Identity::initialize($db,'hub');
		$this->peer = Identity::generate();
		$release = Publication::publish($db);
		$this->body = [
			'proposal_id'=>Identity::generate(),'hub_uuid'=>$hub['uuid'],'base_revision'=>$release['snapshot']['manifest']['revision'],
			'uuid'=>$this->uuid(9400),'kind'=>'manual','target_uuid'=>null,'fields'=>['comment'=>'Описание из предложения'],
		];
	}

	protected function _after(): void
	{
		$this->tx->rollBack();
	}

	private function uuid(int $id): string
	{
		return (new Query())->select('uuid')->from('soft_hub_bindings')->where(['soft_id'=>$id])->scalar();
	}

	private function refused(callable $attempt): void
	{
		try {
			$attempt();
			$this->fail('Ожидался отказ.');
		} catch (DomainException $e) {
			$this->assertNotEmpty($e->getMessage());
		}
	}

	/** Настоящие правила маршрутизации и контроллеры Yii с локальным запросом без сети. */
	public function testReleaseAndProposalRoutes(): void
	{
		$app = Yii::$app;
		[$params,$request,$response,$targets,$session] = [$app->params,$app->request,$app->response,$app->log->targets,$app->user->enableSession];
		try {
			$token = bin2hex(random_bytes(32));
			$app->params['soft.hub.peers'] = [$this->peer=>['sha256'=>hash('sha256',$token),'allow'=>['pull']]];
			$app->params['useRBAC'] = false;
			$app->log->targets = [];
			$call = function (string $method, string $resource, ?array $payload = null) use ($app,$token): array {
				$req = new class extends Request {
					public string $verb;
					/** Метод запроса тестового клиента. */
					public function getMethod(): string { return $this->verb; }
					/** HTTPS эмулируется только внутри теста. */
					public function getIsSecureConnection(): bool { return true; }
				};
				$req->verb = $method;
				$req->setPathInfo('api/'.$resource);
				$req->headers->set('Authorization','Bearer '.$token);
				$req->headers->set('Accept','application/json');
				if ($payload !== null) {
					$req->headers->set('Content-Type','application/json');
					$req->setRawBody(json_encode($payload,JSON_THROW_ON_ERROR));
				}
				$app->set('request',$req);
				$app->set('response',new Response());
				[$route,$args] = $app->urlManager->parseRequest($req);
				$this->assertSame("api/$resource/".($method==='GET' ? 'index' : 'create'),$route);
				return $app->runAction($route,$args);
			};
			$this->assertSame(Publication::latest($app->db),$call('GET','soft-hub-release'));
			$this->assertSame(['error'=>403],$call('POST','soft-hub-proposals',$this->body));
			$app->params['soft.hub.peers'][$this->peer]['allow'] = ['proposals'];
			$this->assertSame(['error'=>403],$call('GET','soft-hub-release'));
			$receipt = $call('POST','soft-hub-proposals',$this->body);
			$this->assertSame('pending',$receipt['state']);
			$this->assertSame($receipt,$call('POST','soft-hub-proposals',$this->body));
			$this->assertSame(['error'=>400],$call('POST','soft-hub-proposals',$this->body+['notepad'=>'private']));
			$this->assertCount(1,Proposal::listing($app->db));
		} finally {
			$app->params = $params;
			$app->log->targets = $targets;
			$app->user->enableSession = $session;
			$app->set('request',$request);
			$app->set('response',$response);
		}
	}

	/** Тот же ID не разрешает сменить отправителя или передать локальные поля. */
	public function testReplayAndReject(): void
	{
		$db = Yii::$app->db;
		$p = $this->body;
		$send = fn($body)=>Proposal::receive($db,$this->peer,$body);
		$this->assertSame('pending',$send($p)['state']);
		$this->refused(fn()=>Proposal::receive($db,Identity::generate(),$p));
		$this->refused(fn()=>$send(['fields'=>['comment'=>'other']]+$p));
		$this->refused(fn()=>$send(['proposal_id'=>Identity::generate(),'fields'=>['notepad'=>'private']]+$p));
		$this->refused(fn()=>$send($p+['source_uuid'=>Identity::generate()]));
		$this->refused(fn()=>$send(['proposal_id'=>Identity::generate(),'base_revision'=>str_repeat('0',64)]+$p));
		Proposal::decide($db,$p['proposal_id'],[],'Не подтверждено','operator');
		$this->assertSame('rejected',$send($p)['state']);
		$this->assertSame('Не подтверждено',$send($p)['reason']);
		$this->assertCount(1,Proposal::listing($db));
		$this->assertNotSame('Описание из предложения',Soft::findOne(9400)->comment);
	}

	/** Правка того же поля и потеря прежнего распознавания блокируют запись. */
	public function testConflictAndMask(): void
	{
		$db = Yii::$app->db;
		$p = $this->body;
		Proposal::receive($db,$this->peer,$p);
		$db->createCommand()->update('soft',['comment'=>'concurrent'],['id'=>9400])->execute();
		Proposal::decide($db,$p['proposal_id'],['comment'],'Ревью','admin');
		$this->assertSame('conflict',Proposal::get($db,$p['proposal_id'])['state']);
		$this->assertSame('concurrent',Soft::findOne(9400)->comment);
		$id = Identity::generate();
		Proposal::receive($db,$this->peer,['proposal_id'=>$id,'fields'=>['items'=>'^Other Product$']]+$p);
		$this->refused(fn()=>Proposal::decide($db,$id,['items'],'Проверка','admin'));
		$this->assertSame('DemoLab Reader',Soft::findOne(9400)->items);
		$this->assertSame('pending',Proposal::get($db,$id)['state']);
	}

	/** Направление слияния определяет оператор хаба через предпросмотр. */
	public function testMergeRequest(): void
	{
		$db = Yii::$app->db;
		foreach ([99160,99161] as $id) {
			$db->createCommand()->insert('soft',['id'=>$id,'descr'=>"Merge $id",'manufacturers_id'=>9400])->execute();
			Identity::bind($db,'soft',$id,Identity::generate(),$this->body['hub_uuid']);
		}
		$p = ['kind'=>'merge','uuid'=>$this->uuid(99160),'target_uuid'=>$this->uuid(99161),'fields'=>[],
			'base_revision'=>Publication::publish($db)['snapshot']['manifest']['revision']]+$this->body;
		$this->assertSame('pending',Proposal::receive($db,$this->peer,$p)['state']);
		$this->refused(fn()=>Proposal::decide($db,$p['proposal_id'],['descr'],'Ревью','operator'));
		$this->assertNotNull(Soft::findOne(99160));
		$merge = new Merge($db);
		$preview = $merge->preview(99160,99161);
		$merge->decide(99160,99161,[],$preview['hash'],'merge','Проверено','admin');
		$this->assertSame('approved',Proposal::get($db,$p['proposal_id'])['state']);
		$this->assertNull(Soft::findOne(99160));
	}

	/** В подключённом режиме обычное сохранение не обходит черновик. */
	public function testLocalGuard(): void
	{
		$db = Yii::$app->db;
		$db->createCommand()->update('soft_hub_installations',[
			'uuid'=>$this->peer,'revision'=>$this->body['base_revision'],
		],['id'=>1])->execute();
		$card = Soft::findOne(9400);
		$card->comment = 'Local override';
		$this->assertFalse($card->save(false));
		$this->assertNotEmpty($card->getErrors('comment'));
		$this->assertNotSame('Local override',Soft::findOne(9400)->comment);
		$card = Soft::findOne(9400);
		$card->notepad = 'Private text';
		$this->assertTrue($card->save(false));
		$this->assertSame('Private text',Soft::findOne(9400)->notepad);
		$this->refused(fn()=>Proposal::prepare($db,9400,null,['notepad'=>'Private text'],'manual'));
		$component = Soft::findOne(9401);
		$component->parents_ids = [];
		$this->assertFalse($component->save(false));
		$this->assertNotEmpty($component->getErrors('parents_ids'));
		$word = \app\models\ManufacturersDict::findOne(9400);
		$word->word = 'changed';
		$this->assertFalse($word->save(false));
		$this->assertFalse($word->delete());
	}
}
