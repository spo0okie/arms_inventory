<?php

namespace app\components\softHub;

use app\models\Soft;
use DomainException;
use yii\db\{Connection,Query};

/** Черновик неизменяем. Повторный POST с тем же UUID одновременно служит запросом решения. */
final class Proposal
{
	private static function json(array $data): string
	{
		return json_encode($data,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
	}

	private static function role(Connection $db, bool $hub): array
	{
		$row = Identity::installation($db);
		if (!$row || !$row['hub_uuid'] || (($row['uuid'] === $row['hub_uuid']) !== $hub) || (!$hub && !$row['revision'])) {
			throw new DomainException($hub ? 'Ревью доступно на хабе.' : 'Требуется подключённый клиент.');
		}
		return $row;
	}

	private static function binding(Connection $db, string $owner, array $where): ?array
	{
		return (new Query())->from('soft_hub_bindings')->where(['owner_uuid'=>$owner]+$where)
			->andWhere(['not',['soft_id'=>null]])->one($db) ?: null;
	}

	/** Эталон нельзя перепривязать по числовому ключу из запроса. */
	public static function isShared(Connection $db, int $id): bool
	{
		if (!$id || !$db->schema->getTableSchema('soft_hub_installations')) return false;
		$row = Identity::installation($db);
		return $row && $row['revision'] && $row['hub_uuid'] && $row['hub_uuid'] !== $row['uuid']
			&& self::binding($db,$row['hub_uuid'],['soft_id'=>$id]) !== null;
	}

	private static function validate(array $body, string $hub): void
	{
		$keys = ['proposal_id','hub_uuid','base_revision','uuid','kind','target_uuid','fields'];
		if (count($body)!==count($keys) || array_diff($keys,array_keys($body)) || $body['hub_uuid']!==$hub
			|| !is_string($body['base_revision']) || !preg_match('/^[a-f0-9]{64}$/D',$body['base_revision'])
			|| !is_array($body['fields']) || !in_array($body['kind'],['manual','ai','merge'],true)) {
			throw new DomainException('Неверные поля предложения.');
		}
		Identity::check($body['proposal_id']);
		Identity::check($body['uuid']);
		if ($body['kind']==='merge') {
			Identity::check($body['target_uuid']);
			if ($body['fields'] || $body['uuid']===$body['target_uuid']) throw new DomainException('Неверная пара.');
			return;
		}
		if ($body['target_uuid']!==null || !$body['fields'] || array_diff(array_keys($body['fields']),Snapshot::FIELDS['soft'])) {
			throw new DomainException('Нужны изменения только общих полей.');
		}
		foreach ($body['fields'] as $name=>$value) {
			if (!is_string($value) || strlen($value)>65535 || str_contains($value,"\0")
				|| (in_array($name,['descr','comment'],true) && mb_strlen($value)>255)
				|| ($name==='descr' && trim($value)==='')) throw new DomainException("Недопустимое поле $name.");
			if ($name==='links') foreach (preg_split('/\R/',$value) as $link) {
				if (trim($link)==='') continue;
				if (!filter_var(trim($link),FILTER_VALIDATE_URL) || !in_array(parse_url(trim($link),PHP_URL_SCHEME),['https','http'],true)
					|| parse_url(trim($link),PHP_URL_USER)!==null) throw new DomainException('Ожидался веб-адрес без авторизации.');
			}
		}
	}

	/** Разность относительно принятой ревизии без локальных полей и без изменения модели. */
	public static function prepare(Connection $db, int $id, ?int $target, array $fields, string $kind): array
	{
		$client = self::role($db,false);
		$find = static fn($pk)=>self::binding($db,$client['hub_uuid'],['soft_id'=>$pk])['uuid']
			?? throw new DomainException('Нужна карточка подключённого хаба.');
		$uuid = $find($id);
		$other = $target === null ? null : $find($target);
		$baseline = Pull::baseline($db);
		$base = array_column($baseline['soft'],null,'uuid')[$uuid] ?? throw new DomainException('Нет исходной карточки.');
		if (array_diff(array_keys($fields),Snapshot::FIELDS['soft'])) throw new DomainException('Локальные поля не передаются.');
		$before = $changes = [];
		foreach ($fields as $key=>$value) {
			if (!is_string($value)) throw new DomainException("Неверное поле $key.");
			$value = str_replace("\r\n","\n",$value);
			if ($value===str_replace("\r\n","\n",(string)$base[$key])) continue;
			$before[$key] = $base[$key];
			$changes[$key] = $value;
		}
		return ['uuid'=>$uuid,'base_revision'=>$baseline['manifest']['revision'],'kind'=>$other ? 'merge' : $kind,
			'target_uuid'=>$other,'fields'=>$changes,'before'=>$before];
	}

	/** Подтверждение предпросмотра в клиентской БД. Сеть не используется. */
	public static function draft(Connection $db, array $preview, string $author): string
	{
		return $db->transaction(static function () use ($db,$preview,$author) {
			$row = self::role($db,false);
			$body = ['proposal_id'=>Identity::generate(),'hub_uuid'=>$row['hub_uuid']]+$preview;
			unset($body['before']);
			self::validate($body,$row['hub_uuid']);
			$id = self::binding($db,$row['hub_uuid'],['uuid'=>$body['uuid']])['soft_id'] ?? 0;
			$target = self::binding($db,$row['hub_uuid'],['uuid'=>$body['target_uuid']])['soft_id'] ?? null;
			if ($preview!==self::prepare($db,$id,$target,$body['fields'],$body['kind']) || trim($author)==='') {
				throw new DomainException('Обновите предпросмотр.');
			}
			self::insert($db,$body,$preview['before'],$row['uuid'],$author,'draft');
			return $body['proposal_id'];
		});
	}

	private static function insert(Connection $db, array $body, array $before, string $source, string $author, string $state): void
	{
		$db->createCommand()->insert('soft_hub_proposals',[
			'proposal_id'=>$body['proposal_id'],'source_uuid'=>$source,'author'=>$author,'payload'=>self::json($body),
			'before'=>self::json($before),'accepted'=>'[]','state'=>$state,'created_at'=>gmdate('Y-m-d H:i:s'),
		])->execute();
	}

	private static function expand(Connection $db, array $row, ?array $ids = null): array
	{
		foreach (['payload','before','accepted'] as $field) $row[$field] = json_decode($row[$field],true,32,JSON_THROW_ON_ERROR);
		$p = $row['payload'];
		$find = static fn($uuid)=>$ids === null
			? (self::binding($db,$p['hub_uuid'],['uuid'=>$uuid])['soft_id'] ?? null) : ($ids[$uuid] ?? null);
		$row['local_id'] = $find($p['uuid']);
		$row['target_id'] = $p['target_uuid'] ? $find($p['target_uuid']) : null;
		return $row;
	}

	/** Одна запись для формы ревью. */
	public static function get(Connection $db, string $id): array
	{
		Identity::check($id);
		$row = (new Query())->from('soft_hub_proposals')->where(['proposal_id'=>$id])->one($db);
		if (!$row) throw new DomainException('Нет предложения.');
		return self::expand($db,$row);
	}

	/** Последние предложения с локальными ссылками. */
	public static function listing(Connection $db, int $offset = 0, int $limit = 100): array
	{
		$rows = (new Query())->from('soft_hub_proposals')->orderBy('created_at DESC,proposal_id')
			->offset($offset)->limit($limit)->all($db);
		$uuids = [];
		foreach ($rows as $row) {
			$p = json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
			$uuids[] = $p['uuid'];
			if ($p['target_uuid']) $uuids[] = $p['target_uuid'];
		}
		$ids = (new Query())->select(['soft_id','uuid'])->from('soft_hub_bindings')
			->where(['uuid'=>$uuids])->indexBy('uuid')->column($db);
		return array_map(static fn($row)=>self::expand($db,$row,$ids),$rows);
	}

	/** Аутентифицированный источник приходит от HubAccess. Никогда не применяется содержимое при приёме. */
	public static function receive(Connection $db, string $source, array $body): array
	{
		Identity::check($source);
		$hub = self::role($db,true)['uuid'];
		self::validate($body,$hub);
		if ($source===$hub) throw new DomainException('Собственный источник.');
		return $db->transaction(static function () use ($db,$body,$source,$hub) {
			$id = $body['proposal_id'];
			$row = $db->createCommand('SELECT * FROM soft_hub_proposals WHERE proposal_id=:id FOR UPDATE',[':id'=>$id])->queryOne();
			if ($row && ($row['source_uuid']!==$source || $row['payload']!==self::json($body))) {
				throw new DomainException('Другой источник или тело.');
			}
			if (!$row) {
				$published = (new Query())->select('payload')->from('soft_hub_releases')
					->where(['revision'=>$body['base_revision'],'hub_uuid'=>$hub])->scalar($db);
				if (!$published) throw new DomainException('Неизвестная базовая ревизия.');
				$base = array_column(json_decode($published,true,64,JSON_THROW_ON_ERROR)['snapshot']['soft'],null,'uuid');
				if (!isset($base[$body['uuid']]) || ($body['target_uuid'] && !isset($base[$body['target_uuid']]))) {
					throw new DomainException('Карточки нет в исходном выпуске.');
				}
				$before = array_intersect_key($base[$body['uuid']],$body['fields']);
				self::insert($db,$body,$before,$source,'installation','pending');
			}
			$row = self::get($db,$id);
			if ($body['kind']==='merge' && $row['state']==='pending') {
				$op = (new Query())->from('soft_hub_merges')->where(['source_uuid'=>$hub,'old_uuid'=>$body['uuid']])->one($db);
				if ($op) {
					$ok = $op['new_uuid']===$body['target_uuid'];
					self::result($db,$id,$ok ? 'approved' : 'conflict',[],$ok ? 'Слияние утверждено.' : 'Другое направление слияния.',$op['author']);
					$row = self::get($db,$id);
				}
			}
			return ['proposal_id'=>$id,'source_uuid'=>$source,'hub_uuid'=>$hub,'digest'=>Catalog::hash($body),
				'state'=>$row['state'],'accepted'=>$row['accepted'],'reason'=>$row['reason'],'published_number'=>$row['published_number']];
		});
	}

	private static function result(Connection $db,string $id,string $state,array $keys,?string $reason,?string $actor): void
	{
		$count = $db->createCommand()->update('soft_hub_proposals',[
			'state'=>$state,'accepted'=>self::json($keys),'reason'=>$reason,'reviewer'=>$actor,'decided_at'=>gmdate('Y-m-d H:i:s'),
		],['proposal_id'=>$id,'state'=>'pending'])->execute();
		if ($count!==1) throw new DomainException('Предложение уже рассмотрено.');
	}

	/** Решение о слиянии принято в отдельном интерфейсе. Не пересылаем внутренний журнал оператору клиента. */
	public static function merged(Connection $db, string $from, string $to, string $actor): void
	{
		$rows = (new Query())->select(['proposal_id','payload'])->from('soft_hub_proposals')->where(['state'=>'pending'])->all($db);
		foreach ($rows as $row) {
			$p = json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
			if ($p['uuid']!==$from && $p['target_uuid']!==$from) continue;
			$ok = $p['uuid']===$from && $p['target_uuid']===$to;
			self::result($db,$row['proposal_id'],$ok ? 'approved' : 'conflict',[],
				$ok ? 'Слияние утверждено.' : 'Карточка объединена с другим продуктом.',$actor);
		}
	}

	/** Передача и запрос решения по неизменяемому предложению. */
	public static function send(Connection $db, string $id, ?callable $transport = null): string
	{
		$client = self::role($db,false);
		$row = self::get($db,$id);
		if ($row['source_uuid']!==$client['uuid'] || !in_array($row['state'],['draft','pending','approved'],true)) {
			throw new DomainException('Отправка недоступна.');
		}
		$p = $row['payload'];
		self::validate($p,$client['hub_uuid']);
		$ack = $transport ? $transport($p) : HubTransport::request('soft-hub-proposals',$p);
		if (($ack['proposal_id'] ?? '')!==$id || ($ack['digest'] ?? '')!==Catalog::hash($p)
			|| ($ack['source_uuid'] ?? '')!==$row['source_uuid'] || ($ack['hub_uuid'] ?? '')!==$client['hub_uuid']
			|| !in_array($ack['state'] ?? null,['pending','approved','rejected','conflict'],true)
			|| (isset($ack['published_number']) && (!is_int($ack['published_number']) || $ack['published_number'] < 1))
			|| !is_array($ack['accepted'] ?? null) || array_diff($ack['accepted'],array_keys($p['fields']))
			|| ($ack['state']==='approved' && !$ack['accepted'] && $p['kind']!=='merge')) {
			throw new DomainException('Неверное подтверждение предложения.');
		}
		return $db->transaction(static function () use ($db,$ack,$id) {
			$db->createCommand()->update('soft_hub_proposals',['state'=>'pending'],['proposal_id'=>$id,'state'=>'draft'])->execute();
			if ($ack['state']!=='pending') {
				$current = self::get($db,$id);
				if ($current['state']==='pending') self::result($db,$id,$ack['state'],$ack['accepted'],$ack['reason'],'hub');
				if ($current['state']==='approved' && $ack['state']==='conflict') {
					$db->createCommand()->update('soft_hub_proposals',['state'=>'conflict','reason'=>$ack['reason']],
						['proposal_id'=>$id,'state'=>'approved'])->execute();
				}
				if (isset($ack['published_number'])) $db->createCommand()->update('soft_hub_proposals',
					['published_number'=>$ack['published_number']],['proposal_id'=>$id,'state'=>'approved'])->execute();
				self::reconcile($db,Pull::baseline($db));
			}
			return self::get($db,$id)['state'];
		});
	}

	/** Только выбранные и не устаревшие поля. Слияние проходит исключительно через штатный Merge. */
	public static function decide(Connection $db,string $id,array $accepted,string $reason,string $author): void
	{
		if (trim($reason)==='' || trim($author)==='') throw new DomainException('Укажите автора и причину.');
		WriteGuard::run($db,static function (WriteGuard $guard) use ($db,$id,$accepted,$reason,$author) {
			self::role($db,true);
			$row = self::get($db,$id);
			$p = $row['payload'];
			if ($row['state']!=='pending' || !array_is_list($accepted) || array_diff($accepted,array_keys($p['fields']))) {
				throw new DomainException('Проверьте состояние и выбранные поля.');
			}
			if (!$accepted) {
				self::result($db,$id,'rejected',[],$reason,$author);
				return;
			}
			$model = $row['local_id'] ? Soft::findOne($row['local_id']) : null;
			$values = array_intersect_key($p['fields'],array_flip($accepted));
			foreach ($values as $key=>$value) {
				if (!$model || $model->$key!==$row['before'][$key]) {
					self::result($db,$id,'conflict',[],"Поле $key уже изменилось. ".$reason,$author);
					return;
				}
			}
			$masks = [];
			foreach (['items','additional'] as $key) {
				if (isset($values[$key])) array_push($masks,...explode("\n",$model->$key."\n".$values[$key]));
			}
			$check = $masks ? RecognitionCheck::capture($db,$masks) : null;
			$model->setAttributes($values,false);
			if (!$model->validate(array_keys($values))) throw new DomainException(implode(' ',$model->getFirstErrors()));
			$db->createCommand()->update('soft',$values+['updated_by'=>mb_substr($author,0,32)],['id'=>$model->id])->execute();
			if ($check) $guard->enqueue($check->verify($model->id,true));
			self::result($db,$id,'approved',$accepted,$reason,$author);
		});
	}

	private static function included(array $row, array $cards, array $ops): bool
	{
		$p = $row['payload'];
		$card = $cards[$p['uuid']] ?? null;
		if ($p['kind']==='merge') return !$card && ($ops[$p['uuid']] ?? null)===$p['target_uuid'];
		if (!$card) return false;
		foreach ($row['accepted'] as $field) if ($card[$field]!==$p['fields'][$field]) return false;
		return true;
	}

	/** На хабе запоминаем первый выпуск принятой правки, даже если клиент его пропустит. */
	public static function published(Connection $db, array $release): void
	{
		$cards = array_column($release['snapshot']['soft'],null,'uuid');
		$ops = array_column($release['merges'],'new_uuid','old_uuid');
		$query = (new Query())->from('soft_hub_proposals')->where(['state'=>'approved','published_number'=>null]);
		foreach ($query->all($db) as $row) {
			$data = self::included(self::expand($db,$row,[]),$cards,$ops) ? ['published_number'=>$release['number']]
				: ['state'=>'conflict','reason'=>'Утверждённое значение изменилось до выпуска. '.$row['reason']];
			$db->createCommand()->update('soft_hub_proposals',$data,['proposal_id'=>$row['proposal_id']])->execute();
		}
	}

	/** Снять ожидание после установки соответствующего или более нового выпуска. */
	public static function reconcile(Connection $db, array $snapshot): void
	{
		$cards = array_column($snapshot['soft'],null,'uuid');
		$release = Publication::latest($db);
		$ops = array_column($release['merges'] ?? [],'new_uuid','old_uuid');
		$query = (new Query())->from('soft_hub_proposals')->where(['state'=>'approved','source_uuid'=>Identity::installation($db)['uuid']]);
		foreach ($query->all($db) as $row) {
			if (self::included(self::expand($db,$row,[]),$cards,$ops)) $data = ['state'=>'applied'];
			elseif ($row['published_number'] && ($release['number'] ?? 0) >= $row['published_number']) {
				$data = ['state'=>'conflict','reason'=>'В более позднем выпуске значение изменилось. '.$row['reason']];
			} else continue;
			$db->createCommand()->update('soft_hub_proposals',$data,['proposal_id'=>$row['proposal_id']])->execute();
		}
	}
}
