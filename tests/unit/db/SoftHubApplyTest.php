<?php

namespace tests\unit\db;

use app\components\softHub\{Acceptance, Catalog, Identity, Onboarding, Planner, Snapshot, WriteGuard};
use app\console\commands\CompsController;
use Codeception\Test\Unit;
use DomainException;
use RuntimeException;
use Yii;
use yii\db\Query;

/** Переход на эталон. На общем тестовом дампе успешно перенесённую строку MyISAM возвращаем явно. */
final class SoftHubApplyTest extends Unit
{
	private function plan(): array
	{
		$db = Yii::$app->db;
		$transaction = $db->beginTransaction();
		try {
			Identity::initialize($db,'hub');
			$doc = Snapshot::build(Catalog::load($db));
		} finally {
			$transaction->rollBack();
		}
		$db->createCommand()->update('soft',['comment'=>'old'],['id'=>9401])->execute();
		$db->createCommand()->insert('soft',['descr'=>'Private','manufacturers_id'=>9400])->execute();
		$local = (int)$db->lastInsertID;
		$db->createCommand()->insert('soft_in_lics',['soft_id'=>9400,'lics_id'=>1])->execute();
		$archive = (new Query())->select('id')->from('comps')->where(['archived'=>1])->scalar($db);
		$db->createCommand()->insert('soft_in_comps',['soft_id'=>9400,'comp_id'=>$archive])->execute();
		$uuid = (new Planner())->build($db,$doc)['actions']['soft'][9400]['target_uuid'];
		return (new Planner())->build($db,$doc,['soft'=>[9400=>['move_to'=>$uuid],$local=>'local']]);
	}

	private function apply(array $plan): string
	{
		$file = Yii::getAlias('@app/tests/_data/arms_demo.sql');
		return Onboarding::apply(Yii::$app->db,$plan,$file,[
			'operator'=>'test','compatible'=>true,'restore_tested'=>true,'maintenance'=>true,
			'plan_hash'=>Catalog::hash($plan),'backup_hash'=>hash_file('sha256',$file),
		]);
	}

	/** Пустой отпечаток не освобождает от пересчёта устаревших обнаружений и контроля зависимостей. */
	public function testMissingTargets(): void
	{
		$db = Yii::$app->db;
		$tx = $db->beginTransaction();
		try {
			$plan = $this->plan();
			$db->createCommand()->update('comps',['raw_soft'=>null],['id'=>9400])->execute();
			$this->assertSame([],Acceptance::recognize($db)[9400]);
			$db->createCommand()->insert('comps_rescan_queue',['comps_id'=>999999,'soft_id'=>null])->execute();
			$db->createCommand()->insert('tags_links',[
				'model_id'=>999999,'tag_id'=>9400,'model_class'=>\app\models\SoftHits::class,
			])->execute();
			$conflict = (new Planner())->build($db,$plan['snapshot'],$plan['decisions']);
			$this->assertContains('dangling_tag',array_column($conflict['issues'],'reason'));
			$this->assertContains('dangling_link',array_column($conflict['issues'],'reason'));
		} finally {
			$tx->rollBack();
		}
	}

	/** Смена PK с обеими сторонами графа, паспортом, лицензией, правилом и списком. */
	public function testTransferAndAcceptance(): void
	{
		$db = Yii::$app->db;
		$listId = (new Query())->select('id')->from('soft_in_lists')->where(['soft_id'=>9400,'list_id'=>9400])->scalar();
		$this->assertNotFalse($listId);
		$tx = $db->beginTransaction();
		try {
			$plan = $this->plan();
			$this->assertSame([], $plan['issues']);
			$hash = $this->apply($plan);
			$this->assertSame($hash,$this->apply($plan));
			$this->assertNull(Identity::installation($db)['revision']);
			$this->assertSame(1,(int)(new Query())->from('soft_hub_imports')->count());
			$id = (new Query())->select('soft_id')->from('soft_in_lists')->where(['id'=>$listId])->scalar();
			$this->assertNotEquals(9400,$id);
			$this->assertFalse((new Query())->from('soft')->where(['id'=>9400])->exists());
			$this->assertNotEquals('old',(new Query())->select('comment')->from('soft')->where(['id'=>9401])->scalar());
			foreach (['soft_in_lics','soft_in_comps','soft_hits','soft_version_tag_rule_products'] as $table) {
				$this->assertTrue((new Query())->from($table)->where(['soft_id'=>$id])->exists(),$table);
			}
			$this->assertTrue((new Query())->from('soft_components')->where(['parent_id'=>$id,'component_id'=>9401])->exists());
			$this->assertTrue((new Query())->from('soft_hub_bindings')->where(['owner_uuid'=>Identity::installation($db)['uuid']])->exists());
			try {
				Acceptance::accept($db,$hash);
				$this->fail('Приёмка без рескана');
			} catch (DomainException $error) {
				$this->assertStringContainsString('comps/rescan',$error->getMessage());
			}
			$this->assertSame(0,(new CompsController('comps',Yii::$app))->actionRescan(100));
			$this->assertSame($plan['revision'],Acceptance::accept($db,$hash));
			$this->assertSame($plan['revision'],Identity::installation($db)['revision']);
		} finally {
			$tx->rollBack();
			$db->createCommand()->update('soft_in_lists',['soft_id'=>9400],['id'=>$listId])->execute();
		}
	}

	/** Отказ после смены назначения. Сбой после записи MyISAM компенсирует точные исходные строки. */
	public function testStaleAndCompensation(): void
	{
		$db = Yii::$app->db;
		$tx = $db->beginTransaction();
		try {
			$plan = $this->plan();
			$db->createCommand()->insert('soft_in_lics',['soft_id'=>9401,'lics_id'=>1])->execute();
			try {
				$this->apply($plan);
				$this->fail('Устаревший план применён');
			} catch (DomainException $error) {
				$this->assertStringContainsString('устаревший',$error->getMessage());
			}
			$links = static fn()=>(new Query())->from('soft_in_lists')->orderBy('id')->all();
			$old = $links();
			try {
				WriteGuard::run($db,function (WriteGuard $guard) use ($db,$old,$links) {
					$db->createCommand()->insert('soft',['descr'=>'Target','manufacturers_id'=>9400])->execute();
					$guard->transfer([9400=>(int)$db->lastInsertID]);
					$this->assertNotSame($old,$links());
					throw new RuntimeException('test-after-myisam');
				});
				$this->fail('Не сработала инъекция сбоя');
			} catch (RuntimeException $error) {
				$this->assertSame('test-after-myisam',$error->getMessage());
			}
			$this->assertSame($old,$links());
			$this->assertTrue((new Query())->from('soft_version_tag_rule_products')->where(['soft_id'=>9400])->exists());
			$this->assertNull(Identity::installation($db));
		} finally {
			$tx->rollBack();
		}
	}
}
