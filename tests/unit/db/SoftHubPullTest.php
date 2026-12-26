<?php

namespace tests\unit\db;

use app\components\softHub\{Catalog, Identity, Merge, Onboarding, Publication, Pull};
use Codeception\Test\Unit;
use DomainException;
use Yii;
use yii\db\Query;

/** Хаб моделируется во вложенной транзакции. Клиент получает только массив выпуска. */
final class SoftHubPullTest extends Unit
{
	private $tx;
	private array $params;

	protected function _before(): void
	{
		$this->params = Yii::$app->params;
		Yii::$app->params['soft.hub.pull'] = true;
		$this->tx = Yii::$app->db->beginTransaction();
	}

	protected function _after(): void
	{
		$this->tx->rollBack();
		Yii::$app->params = $this->params;
	}

	private function hub(): array
	{
		$db = Yii::$app->db;
		$seed = $db->beginTransaction();
		try {
			foreach ([98101,98102,98103] as $i) {
				$db->createCommand()->insert('soft',['id'=>$i,'descr'=>'Fixture '.$i,'manufacturers_id'=>9400])->execute();
			}
			Identity::initialize($db,'hub');
			$first = Publication::publish($db);
			$this->assertSame($first, Publication::publish($db));
			$db->createCommand()->update('soft',['descr'=>'Reader 2'],['id'=>9400])->execute();
			$this->assertSame($first, Publication::latest($db));
			$test = $db->beginTransaction();
			$db->createCommand()->insert('soft',['descr'=>'Unbound','manufacturers_id'=>9400])->execute();
			try {
				Publication::publish($db);
				$this->fail('Выпущена строка без UUID');
			} catch (DomainException) {
				$this->assertSame($first,Publication::latest($db));
			}
			$test->rollBack();
			$merge = new Merge($db);
			foreach ([98101,98102] as $id) {
				$preview = $merge->preview($id,$id+1);
				$merge->decide($id,$id+1,[],$preview['hash'],'merge','Дубли','admin');
				$last = Publication::publish($db);
			}
			$this->assertSame(3,$last['number']);
			$this->assertCount(2,$last['merges']);
			$this->assertStringNotContainsString('local_data',json_encode($last));
			return [$first,$last];
		} finally {
			$seed->rollBack();
		}
	}

	private function client(array $release): array
	{
		$db = Yii::$app->db;
		$snapshot = $release['snapshot'];
		$hub = $snapshot['manifest']['hub_uuid'];
		Identity::initialize($db,'client',$hub);
		$plan = (new \app\components\softHub\Planner())->build($db,$snapshot);
		$check = \app\components\softHub\WriteGuard::run($db,static fn($guard)=>Onboarding::write($db,$guard,$plan,false));
		$db->createCommand()->update('soft_hub_installations',['revision'=>$plan['revision']],['id'=>1])->execute();
		Publication::record($db,$release,[]);
		return $check['ids']['soft'];
	}

	private function refused(array $release): void
	{
		try {
			Pull::sync(Yii::$app->db,static fn()=>$release);
			$this->fail('Ожидался конфликт импорта');
		} catch (DomainException) {
			$this->assertSame(1,Publication::latest(Yii::$app->db)['number']);
		}
	}

	/** Для старого формата без номера выпуска первый pull обязан подтвердить именно исходную ревизию. */
	public function testBootstrapRequiresMatchingRelease(): void
	{
		$db = Yii::$app->db;
		[$first,$last] = $this->hub();
		$this->client($first);
		$db->createCommand()->delete('soft_hub_releases',['number'=>1])->execute();
		$db->createCommand()->insert('soft_hub_imports',[
			'plan_hash'=>Catalog::hash($first),'backup_hash'=>Catalog::hash('backup'),'operator'=>'test',
			'revision'=>$first['snapshot']['manifest']['revision'],'checks'=>json_encode(['snapshot'=>$first['snapshot']]),
			'created_at'=>gmdate('Y-m-d H:i:s'),'accepted_at'=>gmdate('Y-m-d H:i:s'),
		])->execute();
		try {
			Pull::sync($db,static fn()=>$last);
			$this->fail('Загрузили документ без проверки исходной позиции');
		} catch (DomainException $error) {
			$this->assertStringContainsString('Первый выпуск',$error->getMessage());
			$this->assertNull(Publication::latest($db));
		}
		$this->assertSame('applied',Pull::sync($db,static fn()=>$first));
		$this->assertSame($first,Publication::latest($db));
	}

	/** Пропуск ревизии, перенос A и B в C, повтор, конфликт и неизменная позиция. */
	public function testChain(): void
	{
		$db = Yii::$app->db;
		[$first,$last] = $this->hub();
		$ids = $this->client($first);
		$a = $ids[$last['merges'][0]['old_uuid']];
		$b = $ids[$last['merges'][1]['old_uuid']];
		$c = $ids[$last['merges'][1]['new_uuid']];
		$db->createCommand()->insert('soft_in_lics',['soft_id'=>$a,'lics_id'=>1])->execute();
		$db->createCommand()->insert('soft_in_comps',['soft_id'=>$b,'comp_id'=>9400])->execute();
		$gap = $last;
		array_shift($gap['merges']);
		unset($gap['digest']);
		$gap['digest'] = Catalog::hash($gap);
		$this->refused($gap);
		$db->createCommand()->update('soft',['notepad'=>'local'],['id'=>$a])->execute();
		$this->refused($last);
		$db->createCommand()->update('soft',['notepad'=>null],['id'=>$a])->execute();
		$db->createCommand()->update('soft',['descr'=>'manual'],['id'=>9400])->execute();
		$this->refused($last);
		$this->assertSame(3,(int)(new Query())->from('soft_hub_errors')->count());
		$db->createCommand()->update('soft',['descr'=>'Reader'],['id'=>9400])->execute();
		$this->assertSame('applied',Pull::sync($db,static fn()=>$last));
		$this->assertSame('current',Pull::sync($db,static fn()=>$last));
		$this->assertSame(2,(int)(new Query())->from('soft_hub_releases')->count());
		$this->assertSame('Reader 2',(new Query())->from('soft')->select('descr')->where(['id'=>9400])->scalar());
		$this->assertFalse((new Query())->from('soft')->where(['id'=>[$a,$b]])->exists());
		foreach (['soft_in_lics','soft_in_comps'] as $table) {
			$this->assertTrue((new Query())->from($table)->where(['soft_id'=>$c])->exists());
		}
		$this->assertSame(2,(int)(new Query())->from('soft_hub_releases')->max('merge_seq'));
	}

	/** Источник успел получить только A либо только B. Промежуточный продукт локально не создаётся. */
	public function testSingleAncestor(): void
	{
		$db = Yii::$app->db;
		[$first,$last] = $this->hub();
		foreach ([0,1] as $index) {
			$tx = $db->beginTransaction();
			try {
				$uuid = $last['merges'][$index]['old_uuid'];
				$part = $first;
				$part['snapshot']['soft'] = array_values(array_filter($part['snapshot']['soft'],
					static fn($row)=>!str_starts_with($row['descr'],'Fixture ') || $row['uuid']===$uuid));
				$manifest = &$part['snapshot']['manifest'];
				$manifest['sections']['soft'] = ['count'=>count($part['snapshot']['soft']),'sha256'=>Catalog::hash($part['snapshot']['soft'])];
				unset($manifest['revision'],$part['digest']);
				$manifest['revision'] = Catalog::hash($manifest);
				unset($manifest);
				$part['digest'] = Catalog::hash($part);
				$ids = $this->client($part);
				$db->createCommand()->insert('soft_in_lics',['soft_id'=>$ids[$uuid],'lics_id'=>1])->execute();
				$this->assertSame('applied',Pull::sync($db,static fn()=>$last));
				$products = (new Query())->from('soft')->where(['like','descr','Fixture '])->all();
				$this->assertSame(['Fixture 98103'],array_column($products,'descr'));
				$this->assertTrue((new Query())->from('soft_in_lics')->where(['soft_id'=>$products[0]['id']])->exists());
			} finally {
				$tx->rollBack();
			}
		}
	}
}
