<?php

namespace tests\unit\db;

use app\components\softHub\{Catalog, Identity, Planner, Snapshot};
use app\models\{Manufacturers, Soft};
use Codeception\Test\Unit;
use DomainException;
use Yii;
use yii\db\Query;

/** Хаб и клиент получают разные UUID, даже если исходный тестовый дамп общий. */
final class SoftHubPlanTest extends Unit
{
	private function snapshot(): array
	{
		$db = Yii::$app->db;
		$transaction = $db->beginTransaction();
		try {
			Identity::initialize($db, 'hub');
			$doc = Snapshot::build(Catalog::load($db));
			Identity::initialize($db, 'hub');
			$this->assertSame($doc, Snapshot::build(Catalog::load($db)));
			return $doc;
		} finally {
			$transaction->rollBack();
		}
	}

	/** Весь каталог, включая архивные записи, без записей в БД или клиентских данных в снимке. */
	public function testReadOnlyCatalog(): void
	{
		$db = Yii::$app->db;
		$doc = $this->snapshot();
		$json = json_encode($doc, JSON_THROW_ON_ERROR);
		foreach (['soft_id','manufacturers_id','raw_soft','lic_groups','lic-groups','updated_by',
			'notepad','scans_id','soft_in_comps','soft_hits','soft_in_lists','soft_tag_decisions'] as $field) {
			$this->assertStringNotContainsString('"'.$field.'"', $json);
		}
		$read = static fn($db)=>(new Planner())->build($db, $doc);
		$plan = Catalog::read($db, $read);
		$this->assertSame($plan, Catalog::read($db, $read));
		$this->assertNull(Identity::installation($db));
		$this->assertFalse((new Query())->from('soft_hub_bindings')->exists($db));
		$this->assertSame([], $plan['issues']);
		foreach (Identity::IDS as $table=>$_) {
			$this->assertCount((int)(new Query())->from($table)->count('*', $db), $plan['actions'][$table]);
			$this->assertSame([], $plan['actions']['new'][$table]);
			$this->assertSame(['bind'], array_unique(array_column($plan['actions'][$table], 'action')));
		}
		$this->assertSame('MyISAM', $plan['engines']['soft_in_lists']);
		$this->assertSame([9401], $plan['actions']['soft'][9400]['links']['components']);
		$this->assertSame([9400], $plan['actions']['soft'][9401]['links']['parents']);
		$this->assertNotEmpty($plan['actions']['soft'][9400]['links']['soft_version_tag_rule_products']);
	}

	/** Имя совпадает у двух производителей. Дубль внутри одного требует решения, старую связь не теряем. */
	public function testAmbiguityAndLinks(): void
	{
		$db = Yii::$app->db;
		$tx = $db->beginTransaction();
		try {
			$db->createCommand()->insert('manufacturers', ['id'=>99101,'name'=>'Another Lab'])->execute();
			$db->createCommand()->insert('soft', ['id'=>99102,'manufacturers_id'=>99101,'descr'=>'Reader'])->execute();
			$doc = $this->snapshot();
			$db->createCommand()->update('soft', ['descr'=>'READER'], ['id'=>99102])->execute();
			$db->createCommand()->insert('soft', ['id'=>99103,'manufacturers_id'=>9400,'descr'=>'Private'])->execute();
			$decisions = ['soft'=>[99103=>'local']];
			$planner = new Planner();
			$before = $planner->build($db, $doc, $decisions);
			$this->assertSame([], $before['issues']);
			$this->assertSame('local', $before['actions']['soft'][99103]['action']);
			$this->assertNotSame($before['actions']['soft'][99102]['target_uuid'], $before['actions']['soft'][9400]['target_uuid']);
			$archived = (new Query())->select('id')->from('comps')->where(['archived'=>1])->scalar($db);
			$this->assertNotFalse($archived);
			$db->createCommand()->insert('soft_in_comps', ['comp_id'=>$archived,'soft_id'=>99102])->execute();
			$after = $planner->build($db, $doc, $decisions);
			$this->assertNotSame($before['local_sha256'], $after['local_sha256']);
			$this->assertEquals(1, $after['actions']['soft'][99102]['links']['soft_in_comps'][0]['archived']);
			$db->createCommand()->insert('soft', ['id'=>99104,'manufacturers_id'=>9400,'descr'=>'Reader'])->execute();
			$db->createCommand()->insert('soft_in_lics', ['lics_id'=>9999999,'soft_id'=>99104])->execute();
			$conflict = $planner->build($db, $doc, $decisions);
			$this->assertContains('dangling_link', array_column($conflict['issues'], 'reason'));
			foreach ([9400,99104] as $id) $this->assertSame('ambiguous', $conflict['actions']['soft'][$id]['reason']);
			$this->assertSame('blocked', $conflict['actions']['new']['soft'][0]['action']);
			$this->assertSame('bind', $conflict['actions']['soft'][99102]['action']);
		} finally {
			$tx->rollBack();
		}
	}

	/** Реестр приоритетнее имени. Локальную карточку с собственным UUID не перепривязываем. */
	public function testOwnersAndRenames(): void
	{
		$db = Yii::$app->db;
		$doc = $this->snapshot();
		$tx = $db->beginTransaction();
		try {
			$hub = $doc['manifest']['hub_uuid'];
			$client = Identity::initialize($db, 'client', $hub);
			$this->assertFalse((new Query())->from('soft_hub_bindings')->exists($db));
			$planner = new Planner();
			$original = $planner->build($db, $doc);
			$uuid = $original['actions']['soft'][9400]['target_uuid'];
			Identity::bind($db, 'soft', 9400, $uuid, $hub);
			Identity::bind($db, 'soft', 9401, Identity::generate(), $client['uuid']);
			$db->createCommand()->update('soft', ['descr'=>'Old title'], ['id'=>9400])->execute();
			$vendor = (new Query())->select('manufacturers_id')->from('tech_models')
				->where(['not',['manufacturers_id'=>null]])->scalar($db);
			$db->createCommand()->update('manufacturers', ['comment'=>'Local hardware note'], ['id'=>$vendor])->execute();
			$new = new Manufacturers(['name'=>'Private Lab 99100']);
			$this->assertTrue($new->save());
			$product = new Soft(['descr'=>'New internal app','manufacturers_id'=>$new->id]);
			$rescan = Soft::$disable_rescan;
			try {
				Soft::$disable_rescan = true;
				$this->assertTrue($product->save());
			} finally {
				Soft::$disable_rescan = $rescan;
			}
			$plan = $planner->build($db, $doc);
			$this->assertSame('keep', $plan['actions']['soft'][9400]['action']);
			$this->assertSame($uuid, $plan['actions']['soft'][9400]['target_uuid']);
			$this->assertSame('local_uuid_collision', $plan['actions']['soft'][9401]['reason']);
			$this->assertSame($client['uuid'], $plan['actions']['soft'][$product->id]['owner_uuid']);
			$this->assertSame('local', $plan['actions']['manufacturers'][$new->id]['action']);
			$this->assertSame('hardware_vendor_change', $plan['actions']['manufacturers'][$vendor]['reason']);
		} finally {
			$tx->rollBack();
		}
	}

	/** Повреждение поля после упаковки делает ревизию недействительной. */
	public function testTampering(): void
	{
		$doc = $this->snapshot();
		$doc['soft'][0]['items'] = 'edited';
		$this->expectException(DomainException::class);
		Snapshot::validate($doc);
	}

	/** Цикл можно получить и комбинацией старых и новых связей. */
	public function testCycle(): void
	{
		$this->expectException(DomainException::class);
		Snapshot::checkGraph([['a','b'],['b','c'],['c','a']]);
	}
}
