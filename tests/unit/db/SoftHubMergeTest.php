<?php

namespace tests\unit\db;

use app\components\softHub\{Candidates, Catalog, Identity, Merge, Planner, Snapshot};
use app\controllers\SoftHubController;
use Codeception\Test\Unit;
use DomainException;
use Yii;
use yii\db\Query;
use yii\helpers\Url;
use yii\web\{JqueryAsset, UrlManager, View};

/** Пары и операции локальны, тесты не трогают строки MyISAM. */
final class SoftHubMergeTest extends Unit
{
	private function product(int $id, string $name, string $rules = '', int $vendor = 9400): void
	{
		Yii::$app->db->createCommand()->insert('soft', [
			'id'=>$id,'manufacturers_id'=>$vendor,'descr'=>$name,'items'=>$rules,
		])->execute();
	}

	private function findPair(Candidates $candidates, int $id, int $target, bool $unassessed = false): ?array
	{
		foreach ($candidates->pairs(1000, $unassessed) as $pair) {
			if ($pair['left']['id'] === $id && $pair['right']['id'] === $target) return $pair;
		}
		return null;
	}

	private function refused(callable $work, string $reason): void
	{
		try {
			$work();
			$this->fail('Ожидался отказ.');
		} catch (DomainException $error) {
			$this->assertStringContainsString($reason, $error->getMessage());
		}
	}

	/** Проверка PHP-шаблона и правил доступа без веб-сервера и публикации ассетов. */
	public function testReviewHtml(): void
	{
		$app = Yii::$app;
		$transaction = $app->db->beginTransaction();
		$previous = $app->controller;
		$manager = Url::$urlManager;
		try {
			$this->product(98101, 'Local <test>');
			$this->product(98102, 'Local test');
			$installation = Identity::initialize($app->db, 'hub');
			$review = (new Merge($app->db))->preview(98101, 98102);
			$controller = $app->controller = new SoftHubController('soft-hub', $app);
			$controller->view = new View(['assetBundles'=>[JqueryAsset::class=>new JqueryAsset(['sourcePath'=>null])]]);
			Url::$urlManager = new UrlManager(['scriptUrl'=>'/index-test.php']);
			$this->assertSame(['admin'], $controller->behaviors()['access']['rules'][0]['permissions']);
			$roles = new \yii\rbac\DbManager(['db'=>$app->db]);
			$this->assertTrue($roles->checkAccess(1, 'admin'));
			$this->assertFalse($roles->checkAccess(17, 'admin'));
			$this->assertFalse($roles->checkAccess(null, 'admin'));
			$index = $controller->renderPartial('index', [
				'installation'=>$installation, 'pairs'=>(new Candidates($app->db))->pairs(),
			]);
			$this->assertStringContainsString('Проверить пару', $index);
			$html = $controller->renderPartial('review', ['review'=>$review,'reason'=>'']);
			$this->assertStringContainsString('Local &lt;test&gt;', $html);
			$this->assertStringContainsString('fields[descr]', $html);
			$this->assertStringContainsString($review['hash'], $html);
			$this->assertStringContainsString('Объединить и удалить #98101', $html);
			$this->assertStringContainsString('method="post"', $html);
		} finally {
			$transaction->rollBack();
			$app->controller = $previous;
			Url::$urlManager = $manager;
		}
	}

	/** Омоним, разные поколения, точные маски, фактическое пересечение и устаревшие решения. */
	public function testCandidatesAndReview(): void
	{
		$db = Yii::$app->db;
		$transaction = $db->beginTransaction();
		try {
			$db->createCommand()->insert('manufacturers', ['id'=>98101, 'name'=>'Second maker'])->execute();
			$this->product(98101, 'Example Workbench 2019', '^Old Package$');
			$this->product(98102, 'Example.Workbench 2019', '^New Package$');
			$this->product(98103, 'Example Workbench 2022');
			$this->product(98104, 'Example Workbench 2019', '', 98101);
			$this->product(98105, 'Separate', '^Old Package$');
			$this->product(98106, 'Independent');
			$this->product(98107, 'Renamed', '^Real alternative');
			foreach ([98101,98106] as $id) {
				$db->createCommand()->insert('soft_hits', [
					'comp_id'=>3,'soft_id'=>$id,'hits'=>'[{"string":"Real alternative package"}]',
				])->execute();
			}
			Identity::initialize($db, 'standalone');
			Identity::ensureLocal($db);
			$index = new Candidates($db);
			$this->assertNull($this->findPair($index, 98101, 98103));
			$this->assertNull($this->findPair($index, 98101, 98104));
			$this->assertNotNull($this->findPair($index, 98101, 98105));
			$this->assertNotNull($this->findPair($index, 98101, 98106));
			$this->assertNotNull($this->findPair($index, 98106, 98107));
			$suggestions = $index->suggest('Example Workbench 2019', 'DemoLab', 1);
			$this->assertCount(1, $suggestions);
			$this->assertArrayNotHasKey('id', $suggestions[0]);
			$this->assertArrayHasKey('uuid', $suggestions[0]);
			$this->assertGreaterThan(0, $index->scan(1000));
			$this->assertSame(0, $index->scan(1000));
			$pair = $this->findPair($index, 98101, 98102);
			$this->assertNotNull($pair);
			$this->assertTrue($index->assess($pair, 86, 'Общее имя'));
			$this->assertFalse($index->assess($pair, 99, 'Повтор'));
			$this->assertNull($this->findPair($index, 98101, 98102, true));
			$this->assertNotNull($this->findPair($index, 98101, 98102));
			$merge = new Merge($db);
			$preview = $merge->preview(98102, 98101);
			$merge->decide(98102, 98101, [], $preview['hash'], 'different', 'Разные программы', 'admin');
			$this->assertNull($this->findPair($index, 98101, 98102));
			$this->assertFalse($index->assess($pair, 99, 'Ещё один повтор'));
			$db->createCommand()->update('soft', ['items'=>'^Changed$'], ['id'=>98101])->execute();
			$this->assertNotNull($this->findPair($index, 98101, 98102, true));
			$this->assertFalse($index->assess($pair, 50, 'Старая подпись'));
			$this->assertFalse((new Query())->from('soft_hub_merges')->exists($db));
		} finally {
			$transaction->rollBack();
		}
	}

	/** Проверка подписи, переноса паспорта архивной ОС, выбора полей и журнала цепочки. */
	public function testMergeAndJournal(): void
	{
		$db = Yii::$app->db;
		$transaction = $db->beginTransaction();
		try {
			foreach ([98101,98102,98103] as $id) $this->product($id, "Demo duplicate $id");
			$owner = Identity::initialize($db, 'hub');
			$merge = new Merge($db);
			$preview = $merge->preview(98101, 98102);
			$archived = (new Query())->select('id')->from('comps')->where(['archived'=>1])->scalar($db);
			$db->createCommand()->insert('soft_in_comps', ['comp_id'=>$archived,'soft_id'=>98101])->execute();
			$this->refused(fn()=>$merge->decide(98101, 98102, [], $preview['hash'], 'merge', 'Дубль', 'admin'), 'предпросмотр');
			$changes = ['descr'=>'Combined product','comment'=>'Проверенное описание','items'=>'^Unique test only$'];
			$preview = $merge->preview(98101, 98102, $changes);
			$this->assertEquals(1, $preview['links'][98101]['soft_in_comps'][0]['archived']);
			$merge->decide(98101, 98102, $changes, $preview['hash'], 'merge', 'Дубль', 'admin');
			$this->assertFalse((new Query())->from('soft')->where(['id'=>98101])->exists($db));
			$this->assertSame('Combined product', (new Query())->select('descr')->from('soft')->where(['id'=>98102])->scalar($db));
			$this->assertTrue((new Query())->from('comps_rescan_queue')->where(['comps_id'=>$archived])->exists($db));
			$second = $merge->preview(98102, 98103);
			$merge->decide(98102, 98103, [], $second['hash'], 'merge', 'Третья карточка', 'admin');
			$this->assertTrue((new Query())->from('soft_in_comps')->where(['soft_id'=>98103,'comp_id'=>$archived])->exists($db));
			$log = (new Query())->from('soft_hub_merges')->orderBy('seq')->all($db);
			$this->assertSame([1,2], array_column($log, 'seq'));
			$this->assertSame($owner['uuid'], $log[0]['source_uuid']);
			$this->assertSame($preview['cards'][98101]['uuid'], $log[0]['old_uuid']);
			$this->assertSame($log[0]['new_uuid'], $log[1]['old_uuid']);
			$this->assertSame($second['cards'][98103]['uuid'], $log[1]['new_uuid']);
		} finally {
			$transaction->rollBack();
		}
	}

	/** Две локальные можно объединить. Эталон разрешён только как неизменяемый приёмник. */
	public function testClientBoundariesAndRepeatedImport(): void
	{
		$db = Yii::$app->db;
		$transaction = $db->beginTransaction();
		try {
			$seed = $db->beginTransaction();
			$hub = Identity::initialize($db, 'hub')['uuid'];
			$snapshot = Snapshot::build(Catalog::load($db));
			$catalog = Catalog::load($db);
			$seed->rollBack();
			$own = Identity::initialize($db, 'client', $hub)['uuid'];
			foreach ([9400,9401] as $id) Identity::bind($db, 'soft', $id, $catalog['soft'][$id]['uuid'], $hub);
			foreach ([98101,98102] as $id) {
				$this->product($id, "Local variation $id");
				Identity::bind($db, 'soft', $id, Identity::generate(), $own);
			}
			$merge = new Merge($db);
			$preview = $merge->preview(98101, 98102);
			$merge->decide(98101, 98102, [], $preview['hash'], 'merge', 'Локальные дубли', 'admin');
			foreach ([[9400,98102,'reverse'],[9400,9401,'propose']] as [$id,$target,$mode]) {
				$preview = $merge->preview($id, $target);
				$this->assertSame($mode, $preview['mode']);
				$this->refused(fn()=>$merge->decide($id, $target, [], $preview['hash'], 'merge', 'Дубль', 'admin'), 'направление');
			}
			$this->refused(fn()=>$merge->preview(98102, 9400, ['descr'=>'Injected']), 'запрещено');
			$db->createCommand()->update('soft', ['notepad'=>'Служебное примечание'], ['id'=>98102])->execute();
			$blocked = $merge->preview(98102, 9400);
			$this->assertStringContainsString('notepad', $blocked['issues'][0]['reason']);
			$this->refused(fn()=>$merge->decide(98102, 9400, [], $blocked['hash'], 'merge', 'Дубль', 'admin'), 'конфликты');
			$db->createCommand()->update('soft', ['notepad'=>null], ['id'=>98102])->execute();
			$preview = $merge->preview(98102, 9400);
			$this->assertSame('attach', $preview['mode']);
			$merge->decide(98102, 9400, [], $preview['hash'], 'merge', 'Привязка', 'admin');
			$this->assertSame($catalog['soft'][9400], Catalog::load($db)['soft'][9400]);
			$plan = (new Planner())->build($db, $snapshot);
			$this->assertSame([], $plan['issues']);
			$this->assertSame([], $plan['actions']['new']['soft']);
			$this->assertSame([$own], (new Query())->select('source_uuid')->distinct()->from('soft_hub_merges')->column($db));
		} finally {
			$transaction->rollBack();
		}
	}

	/** Потеря распознавания откатывает перенос, а цикл виден ещё до решения. */
	public function testRecognitionAndGraph(): void
	{
		$db = Yii::$app->db;
		$transaction = $db->beginTransaction();
		try {
			$this->product(98101, 'Signal', '^DemoLab Signal$');
			$this->product(98102, 'Target');
			Identity::initialize($db, 'hub');
			$merge = new Merge($db);
			$cycle = $merge->preview(9400, 9401);
			$this->assertStringContainsString('Цикл', $cycle['issues'][0]['reason']);
			$this->refused(fn()=>$merge->decide(9400, 9401, [], $cycle['hash'], 'merge', 'Цикл', 'admin'), 'конфликты');
			$db->createCommand()->update('comps', [
				'raw_soft'=>'{"name":"DemoLab Signal","publisher":"DemoLab","version":"2.2"}',
			], ['id'=>3])->execute();
			$db->createCommand()->insert('soft_in_comps', ['comp_id'=>3,'soft_id'=>98101])->execute();
			$review = $merge->preview(98101, 98102);
			$this->assertContains(3, $review['compIds']);
			$this->refused(fn()=>$merge->decide(98101, 98102, [], $review['hash'], 'merge', 'Дубль', 'admin'), 'Потеря распознавания');
			$this->assertTrue((new Query())->from('soft_in_comps')->where(['soft_id'=>98101,'comp_id'=>3])->exists($db));
			$this->assertFalse((new Query())->from('soft_hub_merges')->exists($db));
			$fields = ['items'=>'^DemoLab Signal$'];
			$review = $merge->preview(98101, 98102, $fields);
			$merge->decide(98101, 98102, $fields, $review['hash'], 'merge', 'Маска сохранена', 'admin');
			$this->assertTrue((new Query())->from('soft_in_comps')->where(['soft_id'=>98102,'comp_id'=>3])->exists($db));
		} finally {
			$transaction->rollBack();
		}
	}
}
