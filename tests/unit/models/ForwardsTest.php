<?php

namespace tests\unit\models;

use app\models\AccessTypes;
use app\models\Aces;
use app\models\Acls;
use app\models\Comps;
use app\models\CompsSearch;
use app\models\DnsNames;
use app\models\NetIps;
use Codeception\Test\Unit;
use Yii;

/**
 * Пробросы (NAT) через записи доступа (docs/dev/access-chains.md, §3):
 * форвард — обычный ACE с признаком aces.is_forward; субъект — адрес входа, ресурс
 * ACL — узел назначения или его адрес, параметры «TCP 443->8443». Признак живёт на
 * записи (хопе), а не на типе доступа: типы остаются обычными (HTTPS, Ovpn), копии
 * «HTTPS forward» не нужны.
 *
 * Опора на демо-данные (tests/_data/demo-seed/11-forwards.sql):
 *   ACE 9100: 55.66.77.81 (ip 26) → ОС MSK-PROXY (34), HTTPS TCP 443->8443
 *   ACE 9101: 55.66.77.81 (ip 26) → адрес 10.0.0.2 (ip 30, ОС MSK-OVPN 20), Ovpn UDP 1194
 *   ACE 9102: 66.77.88.98 (ip 24) → адрес 10.0.0.1 (ip 31, ОС chl-ovpn), Ovpn UDP 1194
 * и имена этапа 10: vpn.taburetka.ru (9004) → оба белых адреса.
 *
 * Данные создаются в транзакции и откатываются (unit-suite без cleanup).
 */
class ForwardsTest extends Unit
{
	/**
	 * @var \UnitTester
	 */
	protected $tester;

	/** @var \yii\db\Transaction */
	private $transaction;

	protected function _before()
	{
		$this->transaction = Yii::$app->db->beginTransaction();
		AccessTypes::invalidateAllItemsCache();
	}

	protected function _after()
	{
		if ($this->transaction && $this->transaction->isActive) {
			$this->transaction->rollBack();
		}
		AccessTypes::invalidateAllItemsCache();
	}

	/** @param Aces[] $aces */
	private function ids(array $aces): array
	{
		$ids = array_map(static fn(Aces $ace) => (int)$ace->id, $aces);
		sort($ids);
		return $ids;
	}

	// --- разбор параметров --------------------------------------------------

	public function testParseForwardParams()
	{
		$this->assertSame(['TCP 443', '8443'], Aces::parseForwardParams('TCP 443->8443'));
		$this->assertSame(['TCP 443', '8443'], Aces::parseForwardParams(' TCP 443  ->  8443 '), 'пробелы вокруг стрелки');
		$this->assertSame(['TCP 443', '8443'], Aces::parseForwardParams('TCP 443→8443'), 'юникодная стрелка');
		$this->assertSame(['TCP 443', '8443'], Aces::parseForwardParams('TCP 443=>8443'));
		$this->assertSame(['UDP 1194', ''], Aces::parseForwardParams('UDP 1194'), 'без стрелки порт не транслируется');
		$this->assertSame(['', ''], Aces::parseForwardParams(''));
	}

	public function testForwardRulesOfAce()
	{
		$ace = Aces::findOne(9100);
		$this->assertTrue($ace->hasForwardAccess());
		$rules = $ace->forwardRules;
		$this->assertCount(1, $rules);
		$this->assertSame('TCP 443', $rules[0]['ext']);
		$this->assertSame('8443', $rules[0]['int']);

		//обычный доступ (RDP/HTTPS из этапа 07) — не проброс
		$plain = Aces::findOne(9001);
		$this->assertFalse($plain->hasForwardAccess());
		$this->assertSame([], $plain->forwardRules);
	}

	// --- признак на записи, а не на типе --------------------------------------

	public function testForwardIsPropertyOfAceNotOfAccessType()
	{
		//тот же обычный тип HTTPS (9001), тот же субъект-адрес — обычный доступ, не проброс
		$acl = new Acls(['comps_id' => 16]);
		$this->assertTrue($acl->save(), print_r($acl->errors, true));
		$ace = new Aces(['acls_id' => $acl->id, 'ips' => '55.66.77.81', 'name' => 'партнёр ходит на узел']);
		$ace->access_types_ids = [9001];
		$ace->setIpParams([9001 => 'TCP 443->8443']);
		$this->assertTrue($ace->save(), print_r($ace->errors, true));

		$this->assertSame([], Comps::findOne(16)->forwardsIn, 'без признака запись — обычный доступ, даже со стрелкой в параметрах');
		$this->assertNotContains((int)$ace->id, $this->ids(NetIps::findOne(26)->forwardsOut));

		//ставим признак — та же запись с тем же типом становится пробросом
		$ace = Aces::findOne($ace->id);
		$ace->is_forward = 1;
		$this->assertTrue($ace->save(), print_r($ace->errors, true));
		$this->assertSame([(int)$ace->id], $this->ids(Comps::findOne(16)->forwardsIn));
		$this->assertContains((int)$ace->id, $this->ids(NetIps::findOne(26)->forwardsOut));
	}

	public function testForwardWithoutIpTypesIsStillVisible()
	{
		//проброс, у которого типы без сетевых параметров (или их нет вовсе), даёт одно правило без портов
		$ace = Aces::findOne(9100);
		Yii::$app->db->createCommand()->delete('access_in_aces', ['aces_id' => 9100])->execute();
		$ace = Aces::findOne(9100);
		$rules = $ace->forwardRules;
		$this->assertCount(1, $rules);
		$this->assertSame('', $rules[0]['ext']);
		$this->assertNull($rules[0]['type']);
	}

	public function testForwardFlagIsPartOfAceSignature()
	{
		//групповые ACL сравнивают записи по сигнатуре: проброс и обычный доступ — разные записи
		$ace = Aces::findOne(9100);
		$asForward = $ace->aceSignature();
		$ace->is_forward = 0;
		$this->assertNotSame($asForward, $ace->aceSignature());
	}

	// --- выборки пробросов --------------------------------------------------

	public function testNodeSeesForwardsToItselfAndToItsIps()
	{
		//ресурс ACL — сама ОС
		$this->assertSame([9100], $this->ids(Comps::findOne(34)->forwardsIn));
		//ресурс ACL — адрес ОС
		$this->assertSame([9101], $this->ids(Comps::findOne(20)->forwardsIn));
		//ОС без пробросов
		$this->assertSame([], Comps::findOne(16)->forwardsIn);
	}

	public function testIpSeesBothDirections()
	{
		$white = NetIps::findOne(26);
		$this->assertSame([9100, 9101], $this->ids($white->forwardsOut), 'белый адрес — вход двух пробросов');
		$this->assertSame([], $white->forwardsIn);

		$grey = NetIps::findOne(30);
		$this->assertSame([9101], $this->ids($grey->forwardsIn), 'серый адрес доступен снаружи');
		$this->assertSame([], $grey->forwardsOut);

		//адрес узла, на который проброс заведён по узлу (а не по адресу), тоже его видит
		$proxyIp = NetIps::findOne(39);
		$this->assertSame([9100], $this->ids($proxyIp->forwardsIn));
	}

	/** Подготовленная страница отдаёт те же сегменты, включая циклические пробросы, без SQL из ячеек. */
	public function testPageSegmentsMatchCardsWithoutLazyQueries()
	{
		// 26 → ОС 34, 24 → 26, 26 → 24. Второй вход в уже посещённый IP замыкает цикл.
		$db = Yii::$app->db;
		$db->createCommand()->update('acls', ['ips_id' => 24], ['id' => 9101])->execute();
		$db->createCommand()->update('acls', ['ips_id' => 26], ['id' => 9102])->execute();
		$query = Comps::find()->where(['id' => [16, 20, 34]])->indexBy('id');
		$expected = [];
		foreach ($query->all() as $comp) $expected[$comp->id] = array_keys($comp->segments);

		$page = $query->all();
		Comps::loadSegments($page);
		$profiling = $db->enableProfiling;
		$db->enableProfiling = true;
		try {
			$before = Yii::getLogger()->getDbProfiling()[0];
			foreach ($page as $comp) {
				$this->assertSame($expected[$comp->id], array_keys($comp->segments));
				foreach ($comp->segments as $segment) $this->assertTrue($segment->isRelationPopulated('marker'));
			}
			$entry = $page[34]->forwardsIn[0]->netIps[0];
			$this->assertSame([9102], $this->ids($entry->forwardsIn));
			$this->assertSame([9101], $this->ids($entry->forwardsIn[0]->netIps[0]->forwardsIn));
			$this->assertSame($before, Yii::getLogger()->getDbProfiling()[0]);
		} finally {
			$db->enableProfiling = $profiling;
		}
	}

	public function testDnsNameChainGoesThroughAllItsIps()
	{
		//vpn.taburetka.ru указывает на оба белых адреса → три проброса
		$this->assertSame([9100, 9101, 9102], $this->ids(DnsNames::findOne(9004)->forwardsOut));
		//имя без адресов никуда не ведёт
		$this->assertSame([], DnsNames::findOne(9005)->forwardsOut);
	}

	/** Проверяет отбор по цепочке пробросов на оборудование, IP и ОС без собственных адресов. */
	public function testSegmentFilterFollowsOnlyActiveForwards()
	{
		$db = Yii::$app->db;
		$db->createCommand()->insert('segments', ['name' => 'Сегмент входа'])->execute();
		$segment = (int)$db->lastInsertID;
		$db->createCommand()->update('networks', ['segments_id' => $segment], ['id' => 17])->execute();
		$db->createCommand()->update('net_ips', ['networks_id' => 17], ['id' => 24])->execute();
		$db->createCommand()->update('net_ips', ['networks_id' => 11], ['id' => 26])->execute();
		// 24 → оборудование с IP 26 → IP 30 (ОС 20) и непосредственно ОС 34 без IP.
		$db->createCommand()->update('techs', ['state_id' => null], ['id' => 1])->execute();
		$db->createCommand()->insert('ips_in_techs', ['techs_id' => 1, 'ips_id' => 26])->execute();
		$db->createCommand()->update('acls', ['techs_id' => 1, 'ips_id' => null], ['id' => 9102])->execute();
		// Вход с адреса самого оборудования замыкает цикл на второй итерации.
		$db->createCommand()->insert('ips_in_aces', ['aces_id' => 9102, 'ips_id' => 26])->execute();
		$db->createCommand()->delete('ips_in_comps', ['comps_id' => 34])->execute();
		$params = ['CompsSearch' => ['segmentName' => 'входа', 'ids' => [20, 34]]];
		$provider = (new CompsSearch())->search($params);
		$this->assertEqualsCanonicalizing([20, 34], $provider->keys);
		$provider->pagination->setPageSize(1);
		$provider->pagination->setPage(1);
		$provider->refresh();
		$this->assertSame(2, $provider->totalCount);
		$this->assertCount(1, $provider->models);

		// Расписание без действующего периода прерывает всю цепочку.
		$db->createCommand()->insert('schedules', ['name' => 'Нет действующих периодов'])->execute();
		$db->createCommand()->update('acls', ['schedules_id' => $db->lastInsertID], ['id' => 9102])->execute();
		$this->assertEquals(0, (new CompsSearch())->search($params)->totalCount);
	}

	/** Сервис наследует сегмент предка до первого собственного назначения. */
	public function testSegmentFilterRespectsServiceOverrides()
	{
		$db = Yii::$app->db;
		$db->createCommand()->insert('segments', ['name' => 'Сегмент сервиса'])->execute();
		$segment = (int)$db->lastInsertID;
		$db->createCommand()->insert('services', ['name' => 'Родитель', 'is_end_user' => 0, 'segment_id' => $segment])->execute();
		$db->createCommand()->insert('services', ['name' => 'Потомок', 'is_end_user' => 0, 'parent_id' => $db->lastInsertID])->execute();
		$child = (int)$db->lastInsertID;
		$db->createCommand()->insert('comps_in_services', ['services_id' => $child, 'comps_id' => 16])->execute();
		$params = ['CompsSearch' => ['segmentName' => 'сегмент серв']];
		$this->assertEquals([16], (new CompsSearch())->search($params)->keys);
		// Старые ссылки сохраняют точный отбор. Имя и ID проверяются на одном сегменте.
		$this->assertEquals([16], (new CompsSearch())->search(['CompsSearch' => ['segmentId' => $segment]])->keys);
		$this->assertSame([], (new CompsSearch())->search(['CompsSearch' => ['segmentId' => 1, 'segmentName' => 'сегмент серв']])->keys);
		$db->createCommand()->update('services', ['segment_id' => 1], ['id' => $child])->execute();
		$this->assertSame([], (new CompsSearch())->search($params)->keys);
	}

	/** Числа и варианты через | ищем в названии сегмента собственного IP. */
	public function testSegmentNameOnOwnIp(): void
	{
		$db = Yii::$app->db;
		$db->createCommand()->insert('segments', ['name' => '987654321'])->execute();
		$segment = (int)$db->lastInsertID;
		// IP 30 принадлежит ОС 20. Название сегмента отличается от его ID.
		$db->createCommand()->update('networks', ['segments_id' => $segment], ['id' => 17])->execute();
		$db->createCommand()->update('net_ips', ['networks_id' => 17], ['id' => 30])->execute();
		$params = ['CompsSearch' => ['segmentName' => '987654321', 'ids' => [20]]];
		$this->assertEquals([20], (new CompsSearch())->search($params)->keys);
		$params['CompsSearch']['segmentName'] = 'несуществующий | 76543';
		$this->assertEquals([20], (new CompsSearch())->search($params)->keys);
		$params['CompsSearch']['segmentName'] = 'несуществующий';
		$this->assertSame([], (new CompsSearch())->search($params)->keys);
	}

	public function testArchivedForwardIsHidden()
	{
		//ОС назначения ушла в архив — доступ к мёртвому ресурсу мёртв, проброс не показываем
		Yii::$app->db->createCommand()->update('comps', ['archived' => 1], ['id' => 34])->execute();
		$this->assertSame([9101], $this->ids(Aces::findForwardsFrom([26])));
	}

	public function testNoFlaggedAcesMeansNoForwards()
	{
		Yii::$app->db->createCommand()->update('aces', ['is_forward' => 0])->execute();
		$this->assertSame([], Aces::findForwardsFrom([26]));
		$this->assertSame([], Aces::findForwardsTo([34], [], [30]));
	}
}
