<?php

use app\components\llm\{LlmClient, LlmProviderInterface};
use app\components\softHub\{Acceptance, Catalog, HubPush, Identity, Observations, Onboarding, Planner, Publication, Pull, RecognitionCheck, RecognitionWorker};
use app\console\commands\CompsController;
use app\components\softHub\Proposal;
use yii\db\{Connection, Query};

/**
 * Приёмка на двух одноразовых восстановлениях учебного дампа.
 * Загрузчик тестовой консоли передаёт соединения. Сценарий сохраняет результат в обеих БД.
 * Доставка и ответ модели имитируются, правила, очередь и распознавание выполняет ARMS.
 */
return static function (Connection $hub, Connection $client): array {
	$checks = 0;
	$check = static function (bool $ok, string $step) use (&$checks): void {
		if (!$ok) throw new RuntimeException("SoftHub E2E: $step");
		$checks++;
	};
	$check(PHP_SAPI === 'cli' && defined('YII_ENV_TEST') && YII_ENV_TEST, 'нужна тестовая консоль');
	$root = dirname(__DIR__, 2);
	$dir = realpath(getenv('SOFT_HUB_TEST_DATADIR') ?: $root.'/runtime/hub-lab-26/db');
	$check($dir !== false && is_dir($dir), 'нет каталога изолированной MariaDB');
	foreach (['hub_test'=>$hub, 'client_test'=>$client] as $name=>$db) {
		$check((bool)preg_match('/^mysql:host=(127\.0\.0\.1|localhost)(;|$)/i', $db->dsn), 'нужен локальный сервер');
		$row = $db->createCommand('SELECT DATABASE() AS db_name, @@datadir AS data_dir')->queryOne();
		$check($row['db_name'] === $name && realpath($row['data_dir']) === $dir, "неверная БД или datadir для $name");
		$check(Identity::installation($db) === null && !$db->getTransaction(), "нужна чистая копия $name");
		$check((new Query())->from('comps')->where(['id'=>9400,'name'=>'DEMO-SW-9400'])->exists($db), 'нет учебной ОС');
		$check((new Query())->from('soft')->where(['id'=>9400,'descr'=>'Reader'])->exists($db), 'нет учебной карточки');
	}
	$app = Yii::$app;
	$original = $app->db;
	$params = $app->params;
	$select = static function (Connection $db) use ($app): void {
		$app->set('db', $db);
		RecognitionCheck::reset();
	};
	$filter = tempnam(Yii::getAlias('@runtime'), 'hub-e2e-');
	try {
		$app->params['notify.enable'] = false;
		$app->params['integrations'] = [];
		$app->params['llm.compatible'] = [];
		$app->params['soft.hub.url'] = '';
		$app->params['soft.hub.token'] = '';
		$app->params['soft.hub.push'] = true;
		$app->params['soft.hub.pull'] = true;
		$app->params['soft.hub.worker'] = ['enabled'=>true, 'batch'=>1];
		// В тестовый канал проходят только поля заданной контрольной строки.
		file_put_contents($filter, '^(?!(Pyxoria|DemoLab|1\.0)$)');
		$app->params['soft.export_filter'] = $filter;

		$select($hub);
		Identity::initialize($hub, 'hub');
		$initial = Publication::publish($hub);
		$select($client);
		$client->createCommand()->insert('soft_in_lics', ['soft_id'=>9400,'lics_id'=>1])->execute();
		$license = (int)$client->lastInsertID;
		$snapshot = $initial['snapshot'];
		$automatic = Catalog::read($client, static fn($db)=>(new Planner())->build($db, $snapshot));
		$check(!$automatic['issues'] && $automatic['actions']['soft'][9400]['action'] === 'bind', 'dry-run');
		$uuid = $automatic['actions']['soft'][9400]['target_uuid'];
		$choices = ['soft'=>[9400=>['move_to'=>$uuid]]];
		$plan = Catalog::read($client, static fn($db)=>(new Planner())->build($db, $initial, $choices));
		$check(!$plan['issues'] && !Identity::installation($client), 'план переноса или запись при планировании');

		// Имитируем подтверждение резервной копии на материале учебного дампа.
		$backup = $root.'/tests/_data/arms_demo.sql';
		$approval = [
			'plan_hash'=>Catalog::hash($plan), 'backup_hash'=>hash_file('sha256', $backup),
			'operator'=>'e2e', 'maintenance'=>true, 'restore_tested'=>true, 'compatible'=>true,
		];
		$hash = Onboarding::apply($client, $plan, $backup, $approval);
		$check(Onboarding::apply($client, $plan, $backup, $approval) === $hash, 'повтор apply');
		$rescan = static function () use ($client, $app, $check): void {
			$queue = (new Query())->from('comps_rescan_queue');
			$check($queue->exists($client), 'ожидалась постановка рескана');
			$check((new CompsController('comps', $app))->actionRescan(1000) === 0, 'код выхода рескана');
			$check(!$queue->exists($client), 'остаток очереди после рескана');
		};
		$rescan();
		$check(Acceptance::accept($client, $hash) === $plan['revision'], 'первичная приёмка');
		$check(Publication::latest($client)===$initial,'позиция журнала при подключении');
		$source = Identity::installation($client)['uuid'];
		$readerId = static fn()=>(int)(new Query())->select('soft_id')->from('soft_hub_bindings')
			->where(['uuid'=>$uuid])->scalar($client);
		$id = $readerId();
		$check($id > 0 && $id !== 9400, 'явная смена PK при переносе');
		$links = static function () use ($check,$client,$license,$id): void {
			$check((new Query())->from('soft_in_lics')->where(['id'=>$license,'soft_id'=>$id,'lics_id'=>1])->exists($client), 'лицензия');
			$check((new Query())->from('soft_version_tag_rule_products')->where(['rule_id'=>9400,'soft_id'=>$id])->exists($client), 'правило тега');
			$check((new Query())->from('soft_components')->where(['parent_id'=>$id,'component_id'=>9401])->exists($client), 'компонент');
		};
		$links();

		$target = ['name'=>'Pyxoria','publisher'=>'DemoLab','version'=>'1.0'];
		$check(!Observations::known($target), 'отпечаток изначально неизвестен');
		$os = ['id'=>9400];
		$raw = (new Query())->select('raw_soft')->from('comps')->where($os)->scalar($client);
		$client->createCommand()->update('comps', ['raw_soft'=>$raw.','.json_encode($target, JSON_THROW_ON_ERROR)], $os)->execute();
		$received = [];
		$send = static function (array $batch) use ($select,$hub,$client,$source,$target,$check,&$received): array {
			$check($batch['observations'] === [$target + ['count'=>1]], 'контракт push');
			$received[] = $batch;
			$select($hub);
			try {
				$ack = Observations::receive($hub, $source, $batch);
				if (count($received) === 1) throw new RuntimeException('lost push response');
				return $ack;
			} finally {
				$select($client);
			}
		};
		try {
			HubPush::send($client, $send);
			$check(false, 'симуляция потери ответа push');
		} catch (RuntimeException $error) {
			$check($error->getMessage() === 'lost push response', 'ожидался обрыв push');
		}
		$check(HubPush::status($client)['pending_rows'] === 1, 'нет ожидающей пачки');
		$check(HubPush::send($client, $send) === 1 && $received[0] === $received[1], 'повтор push');
		$check(HubPush::send($client, $send) === 0 && count($received) === 2, 'лишняя передача');

		$select($hub);
		$check((int)(new Query())->from('soft_hub_batches')->count('*', $hub) === 1, 'дубль пачки');
		$check((int)(new Query())->from('soft_hub_observations')->where(['source_uuid'=>$source, 'known'=>0])
			->sum('count', $hub) === 1, 'частота наблюдений');
		$provider = new class implements LlmProviderInterface {
			public int $calls = 0;
			/** Только тестовый провайдер без сетевого транспорта. */
			public static function available(): bool { return true; }
			/** Ответ только на контрольное имя. */
			public function prompt(string $user, string $system): ?string
			{
				$input = json_decode($user, true, 32, JSON_THROW_ON_ERROR);
				if (++$this->calls !== 1 || $input['name'] !== 'Pyxoria') throw new RuntimeException('Неожиданный запрос.');
				return json_encode([
					'action'=>'create', 'candidate_uuid'=>null,
					'attributes'=>['descr'=>'Pyxoria','manufacturer'=>'DemoLab','comment'=>'Конвертер файлов'],
					'rules'=>['^Pyxoria$'], 'review'=>false, 'explanation'=>'Совпадает точное имя.',
				], JSON_THROW_ON_ERROR);
			}
		};
		$worker = new RecognitionWorker($hub, new LlmClient($provider));
		$check($worker->run(1) === 1 && $worker->run(1) === 0 && $provider->calls === 1, 'повтор обработки');
		$check((new Query())->from('soft_hub_jobs')->where(['state'=>'done','stage'=>'approved'])->exists($hub), 'утверждение');
		$hub->createCommand()->update('soft', ['descr'=>'Reader E2E'], ['id'=>9400])->execute();
		$release = Publication::publish($hub);
		$check($release['number'] > $initial['number'], 'выпуск ревизии');

		$select($client);
		try {
			Pull::sync($client, static fn()=>throw new RuntimeException('lost pull response'));
			$check(false, 'симуляция потери ответа pull');
		} catch (RuntimeException $error) {
			$check($error->getMessage() === 'lost pull response', 'ожидался обрыв pull');
			$check(Identity::installation($client)['revision'] === $plan['revision'], 'позиция продвинулась при обрыве');
		}
		$fetch = static fn()=>$release;
		$check(Pull::sync($client, $fetch) === 'applied', 'применение pull');
		$check($readerId() === $id && (new Query())->from('soft')->where(['id'=>$id,'descr'=>'Reader E2E'])->exists($client),
			'переименование без смены PK');
		$rescan();
		$check(Pull::verify($client) === 1, 'подтверждение после рескана');
		$check(Pull::sync($client, $fetch) === 'current' && !(new Query())->from('comps_rescan_queue')->exists($client), 'повтор pull');
		$check(Observations::known($target), 'распознавание обновлённым каталогом');
		$check((int)(new Query())->from(['h'=>'soft_hits'])->innerJoin(['s'=>'soft'], 's.id=h.soft_id')
			->where(['h.comp_id'=>9400,'h.version'=>'1.0','s.items'=>'^Pyxoria$'])->count('*', $client) === 1, 'soft_hits');
		$check(HubPush::status($client)['changed_keys'] === 0, 'остаток после pull');
		$links();
		$preview = Proposal::prepare($client,$id,null,['comment'=>'Проверенное описание','items'=>'^Private Suggestion$'],'ai');
		$proposal = Proposal::draft($client,$preview,'local-user');
		$deliver = static function (array $body) use ($select,$hub,$client,$source,$check): array {
			$check(!array_diff(array_keys($body),['proposal_id','hub_uuid','uuid','base_revision','target_uuid','fields','kind']),
				'лишние поля в предложении');
			$select($hub);
			try {
				return Proposal::receive($hub,$source,$body);
			} finally {
				$select($client);
			}
		};
		$check(Proposal::send($client,$proposal,$deliver)==='pending','отправка предложения');
		$check(Proposal::send($client,$proposal,$deliver)==='pending','повтор предложения');
		$select($hub);
		$check(count(Proposal::listing($hub))===1,'повтор создал дубль');
		$hub->createCommand()->update('soft',['descr'=>'Preview E2E'],['id'=>9401])->execute();
		$intermediate = Publication::publish($hub);
		$select($client);
		$check(Pull::sync($client,static fn()=>$intermediate)==='applied','промежуточный pull');
		$check(Proposal::get($client,$proposal)['state']==='pending','потерян черновик');
		$select($hub);
		Proposal::decide($hub,$proposal,['comment'],'Проверено без масок','admin');
		$check(Publication::latest($hub)===$intermediate,'ревью изменило опубликованный снимок');
		$release = Publication::publish($hub);
		$select($client);
		$check(Proposal::send($client,$proposal,$deliver)==='approved','нет решения');
		$check(Pull::sync($client,static fn()=>$release)==='applied','получение принятой правки');
		$check(Proposal::get($client,$proposal)['state']==='applied','ожидание не снято');
		$card = (new Query())->from('soft')->where(['id'=>$id])->one($client);
		$check($card['comment']==='Проверенное описание' && $card['items']==='DemoLab Reader','частичное принятие');
		$second = Proposal::draft($client,Proposal::prepare($client,$id,null,['comment'=>'Промежуточное описание'],'manual'),'local-user');
		$check(Proposal::send($client,$second,$deliver)==='pending','повторное предложение');
		$select($hub);
		Proposal::decide($hub,$second,['comment'],'Проверено','admin');
		$select($client);
		$check(Proposal::send($client,$second,$deliver)==='approved','состояние до публикации');
		$select($hub);
		$skipped = Publication::publish($hub);
		$hub->createCommand()->update('soft',['comment'=>'Позднее уточнение'],['id'=>9400])->execute();
		$release = Publication::publish($hub);
		$select($client);
		$check(Pull::sync($client,static fn()=>$release)==='applied','пропуск принятой ревизии');
		$check(Proposal::send($client,$second,$deliver)==='conflict','изменение после пропущенной ревизии');
		$check(Proposal::get($client,$second)['published_number']===$skipped['number'],'номер пропущенной публикации');
		$links();
		return [
			'checks'=>$checks, 'reader_moved_from'=>9400, 'reader_renamed_id'=>$id,
			'push_attempts'=>count($received), 'mock_llm_calls'=>$provider->calls,
			'initial_release'=>$initial['number'], 'final_release'=>$release['number'],
			'client_revision'=>Identity::installation($client)['revision'],
		];
	} finally {
		$select($original);
		$app->params = $params;
		if ($filter && is_file($filter)) unlink($filter);
	}
};
