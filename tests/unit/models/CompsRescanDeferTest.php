<?php

namespace tests\unit\models;

use app\console\commands\CompsController;
use app\models\Comps;
use yii\base\Event;
use yii\console\ExitCode;
use app\models\CompsRescanQueue;
use app\models\Domains;
use app\models\Manufacturers;
use app\models\Soft;
use app\models\SwList;
use Codeception\Test\Unit;
use Yii;

/**
 * Тесты условного/отложенного рескана ПО при сохранении ОС (Comps).
 *
 * Правила:
 *  - скан (softHits_ids из raw_soft+soft_ids) запускается только когда менялся
 *    отпечаток raw_soft или паспортное ПО soft_ids (или взведен forceRescan);
 *  - рядовое сохранение (правка комментария и т.п.) скан не запускает и
 *    заданий в очередь не ставит;
 *  - при soft.deferred_rescan=true скан вместо запуска ставит задание
 *    CompsRescanQueue с soft_id=null, обработчик (cron comps/rescan)
 *    сканирует с forceRescan и чистит очередь.
 *
 * Данные оборачиваются в транзакцию и откатываются (unit-suite без cleanup).
 */
class CompsRescanDeferTest extends Unit
{
	/**
	 * @var \UnitTester
	 */
	protected $tester;

	/** @var \yii\db\Transaction */
	private $transaction;

	/** @var mixed исходное значение параметра отложенного рескана */
	private $savedDeferredParam;
	/** @var bool исходное значение глобальной блокировки рескана */
	private $savedDisableRescan;

	protected function _before()
	{
		$this->transaction = Yii::$app->db->beginTransaction();
		$this->savedDeferredParam = Yii::$app->params['soft.deferred_rescan'] ?? false;
		//статические кэши Soft переживают тесты - отключаем, чтобы скан видел
		//созданные/изменённые в транзакции продукты
		Soft::$disable_cache = true;
		$this->savedDisableRescan = Soft::$disable_rescan;
		Soft::$disable_rescan = false;
	}

	protected function _after()
	{
		Yii::$app->params['soft.deferred_rescan'] = $this->savedDeferredParam;
		Soft::$disable_cache = false;
		Soft::$disable_rescan = $this->savedDisableRescan;
		if ($this->transaction && $this->transaction->isActive) {
			$this->transaction->rollBack();
		}
	}

	/** Отличает паспорт от установки и сохраняет лицензионную привязку к ОС. */
	public function testPassportAndLicensesWithoutDetection(): void
	{
		Yii::$app->params['soft.deferred_rescan'] = false;
		$comp = $this->makeComp(null);
		// В DEMO продукт 899 входит в лицензионную группу 25.
		$group = \app\models\LicGroups::findOne(25);
		$used = $group->usedCount;
		$comp->soft_ids = [899];
		$comp->lic_groups_ids = [25];
		$this->assertTrue($comp->save(false));
		$comp = Comps::findOne($comp->id);
		$this->assertTrue($comp->swList->items[899]['saved']);
		$this->assertFalse($comp->swList->items[899]['found']);
		$this->assertEmpty($comp->softHits_ids);
		$this->assertContains($comp->id, Soft::findOne(899)->comps_ids);
		$this->assertSame($used+1, \app\models\LicGroups::findOne(25)->usedCount);
		$this->assertNotEmpty(\app\models\links\LicLinks::findProductLicenses(899,'comps','groups',$comp->id));
		$comp->forceRescan = true;
		$this->assertTrue($comp->save(false));
		$this->assertSame([899], Comps::findOne($comp->id)->soft_ids);
		$comp->soft_ids = [];
		$this->assertTrue($comp->save(false));
		$this->assertEmpty(Comps::findOne($comp->id)->soft_ids);
	}

	/** Автоматические назначения переживают архивирование, но не удаление установки. */
	public function testStoredInstallationTags(): void
	{
		Yii::$app->params['soft.deferred_rescan'] = false;
		$product = $this->makeSoft('^report-package$');
		$raw = static fn($version)=>json_encode(['name'=>'report-package','publisher'=>'','version'=>$version]);
		$comp = $this->makeComp(implode(',',array_map($raw,['','2.1','2.1','2.2'])));
		$this->assertCount(2,$comp->softInstallations);
		$this->assertSame([$product->id],$comp->softHits_ids);
		$this->assertSame(1,Soft::findOne($product->id)->hitsCount);
		$tag = new \app\models\Tags(['name'=>'Example-CVE-'.uniqid(),'color'=>'#ff0000']);
		$this->assertTrue($tag->save());
		$rule = new \app\models\SoftVersionTagRule(['soft_ids'=>[$product->id],'tag_id'=>$tag->id,
			'format'=>\app\models\SoftVersionTagRule::findOne(9400)->format,
			'conditions'=>\app\models\SoftVersionTagRule::findOne(9400)->conditions]);
		$this->assertTrue($rule->save(),print_r($rule->errors,true));
		$links = static fn()=>\app\models\links\TagsLinks::find()->where(['tag_id'=>$tag->id])
			->select('id')->orderBy('id')->column();
		$initial = $links();
		$this->assertCount(2,$initial);
		$this->assertCount(1,$comp->displayTags);
		$this->assertEmpty($comp->tags);
		$tag->archived = 1;
		$this->assertTrue($tag->save());
		$comp->raw_soft .= ','.$raw('2.3');
		$this->assertTrue($comp->save(false));
		$this->assertSame($initial,$links());
		$this->assertEmpty($comp->displayTags);
		$tag->archived = 0;
		$this->assertTrue($tag->save());
		$this->assertCount(3,$links());
		$comp->raw_soft = $raw('2.1');
		$this->assertTrue($comp->save(false));
		$this->assertSame([$initial[0]],$links());
		$this->assertSame(1,$product->delete());
		$this->assertEmpty($links());
	}

	/** Проверяет повторные правила и удаление полиморфных назначений вместе с объектами. */
	public function testInstallationCleanup(): void
	{
		Yii::$app->params['soft.deferred_rescan'] = false;
		$source = \app\models\SoftVersionTagRule::findOne(9400);
		$duplicate = new \app\models\SoftVersionTagRule([
			'soft_ids'=>[9400,9401], 'tag_id'=>9400, 'format'=>$source->format,'conditions'=>$source->conditions,
		]);
		$this->assertTrue($duplicate->save(),print_r($duplicate->errors,true));
		$count = static fn()=>\app\models\links\TagsLinks::find()->where(['tag_id'=>9400])->count();
		$this->assertEquals(7,$count());
		$this->assertSame(1,$duplicate->delete());
		$this->assertEquals(7,$count());
		$this->assertSame(1,Comps::findOne(9402)->delete());
		$this->assertEquals(5,$count());
		$this->assertEquals(5,\app\models\Tags::findOne(9400)->usage_count);
		$this->assertSame(1,\app\models\Tags::findOne(9400)->delete());
		$this->assertEquals(0,$count());
	}

	/** Смена только выпуска ОС должна изменить теги при том же ID установки. */
	public function testOsOnlyChange(): void
	{
		$comp = Comps::findOne(9705);
		$hit = $comp->softInstallations[0];
		$this->assertEmpty($comp->softwareTags);
		$comp->os = 'Debian GNU/Linux 12';
		$this->assertTrue($comp->save(false));
		$comp = Comps::findOne(9705);
		$this->assertSame($hit->id,$comp->softInstallations[0]->id);
		$this->assertSame([9700],array_column($comp->softwareTags,'id'));
	}

	/** Поиск по подстроке включает обработанные CVE, без повторения ОС и тегов. */
	public function testTagColumn(): void
	{
		$provider = (new \app\models\CompsSearch())->search(['CompsSearch'=>['tagName'=>'CVE']]);
		$this->assertEquals(3,$provider->totalCount);
		$this->assertEqualsCanonicalizing([9400,9401,9402],array_column($provider->models,'id'));
		foreach ($provider->models as $comp) {
			$this->assertSame(['DEMO-CVE-001'],array_column($comp->displayTags,'name'));
		}
	}

	/** Создаёт отдельный продукт с основной маской. */
	private function makeSoft(string $mask): Soft
	{
		$manufacturer = new Manufacturers();
		$manufacturer->setAttributes(['name' => 'RescanTestVendor'], false);
		$this->assertTrue($manufacturer->save(false), print_r($manufacturer->errors, true));

		$soft = new Soft();
		$soft->setAttributes([
			'manufacturers_id' => $manufacturer->id,
			'descr' => 'rescan-test-product',
			'items' => $mask,
			'additional' => '',
		], false);
		$this->assertTrue($soft->save(false), print_r($soft->errors, true));
		return $soft;
	}

	/** Создаёт тестовую ОС с заданным отпечатком ПО. */
	private function makeComp(?string $rawSoft): Comps
	{
		$domain = new Domains();
		$domain->setAttributes([
			'name' => 'rescantst',
			'fqdn' => 'rescantst.local',
			'comment' => 'домен для теста рескана',
		], false);
		$this->assertTrue($domain->save(), print_r($domain->errors, true));

		$comp = new Comps();
		$comp->setAttributes([
			'name' => 'rescantsthost',
			'os' => 'Debian 13',
			'ip' => '',
			'domain_id' => $domain->id,
			'raw_soft' => $rawSoft,
		], false);
		$this->assertTrue($comp->save(false), print_r($comp->errors, true));
		return $comp;
	}

	/** Строка отпечатка софта без издателя (как у пакетов linux) */
	private static function fingerprint(string ...$names): string
	{
		return implode(',', array_map(
			static fn($name) => '{"publisher":"","name":"' . $name . '"}',
			$names
		));
	}

	/** Задания полного рескана (soft_id=null) для ОС */
	private static function fullRescanQueue(Comps $comp): array
	{
		return CompsRescanQueue::find()
			->where(['comps_id' => $comp->id, 'soft_id' => null])
			->all();
	}

	/** Проверяет очередь для существующих обнаружений, новых кандидатов и правил тегирования. */
	public function testProductAndTagRuleRescans()
	{
		Yii::$app->params['soft.deferred_rescan'] = false;
		$product = $this->makeSoft('^queue-old$');
		$old = $this->makeComp(self::fingerprint('queue-old'));
		$new = new Comps(['name'=>'queue-new-host','domain_id'=>$old->domain_id,'ip'=>'','os'=>'Debian 13','raw_soft'=>self::fingerprint('queue-new')]);
		$this->assertTrue($new->save(false));
		$queue = static fn()=>CompsRescanQueue::find()->select('comps_id')->where(['soft_id'=>$product->id])->orderBy('comps_id')->column();
		Yii::$app->params['soft.deferred_rescan'] = true;
		$product->comment = 'Правка описания';
		$this->assertTrue($product->save(false));
		$this->assertSame([], $queue());
		$product->items = '^queue-new$';
		$this->assertTrue($product->save(false));
		$this->assertEquals([$old->id,$new->id], $queue());

		// При немедленном пересканировании старая установка исчезает, новая появляется.
		Yii::$app->params['soft.deferred_rescan'] = false;
		$product->additional = '^queue-extra$';
		$this->assertTrue($product->save(false));
		$this->assertSame([], $queue());
		$this->assertEquals([$new->id], (new \yii\db\Query())->from('soft_hits')->select('comp_id')->where(['soft_id'=>$product->id])->column());

		Yii::$app->params['soft.deferred_rescan'] = true;
		$tag = new \app\models\Tags(['name'=>uniqid('queue-'),'color'=>'#ff0000']);
		$this->assertTrue($tag->save());
		$rule = new \app\models\SoftVersionTagRule(['soft_ids'=>[$product->id],'tag_id'=>$tag->id,
			'format'=>'debian','conditions'=>'{}']);
		$this->assertTrue($rule->save());
		$this->assertSame([], $queue());
		$rule->conditions = json_encode(['update'=>['op'=>'<','value'=>'11']]);
		$this->assertTrue($rule->save());
		$this->assertSame([], $queue());
		$this->assertTrue($rule->save());
		$this->assertSame([], $queue());
		$this->assertEquals(1, $rule->delete());
		$this->assertSame([], $queue());
	}

	/** Обновление пакета заменяет установку и её назначения. */
	public function testPackageVersionOnRescan()
	{
		Yii::$app->params['soft.deferred_rescan'] = false;
		$product = $this->makeSoft('^rescan-test-nginx$');
		$publisher = 'Debian Nginx Maintainers <pkg-nginx-maintainers@alioth-lists.debian.net>';
		$raw = static fn($v) => json_encode(['publisher'=>$publisher, 'name'=>'rescan-test-nginx', 'version'=>$v]);
		$comp = $this->makeComp($raw('1.26.3-3+deb13u9'));
		$search = new \app\models\CompsSearch(['scenario'=>\app\models\CompsSearch::SCENARIO_INSTALLATIONS]);
		$params = ['CompsSearch'=>['linkedSoft_ids'=>$product->id, 'versionFormat'=>'debian',
			'versionConditions'=>['debian'=>['release'=>['op'=>'=', 'value'=>'13'],
				'update'=>['op'=>'<', 'value'=>'11']]]]];
		$this->assertEquals(1, $search->search($params)->totalCount);
		$this->assertSame('1.26.3-3+deb13u9', $search->versionLabel($comp->id));
		$params['CompsSearch']['versionConditions']['debian']['release']['value'] = '12';
		$this->assertEquals(0, $search->search($params)->totalCount);
		// В общем списке ОС условия из ссылки на карточку ПО не применяются.
		$this->assertEquals(1, (new \app\models\CompsSearch())->search($params)->totalCount);
		$tag = new \app\models\Tags(['name'=>'test-version-'.uniqid(),'color'=>'#ff0000']);
		$this->assertTrue($tag->save());
		$rule = new \app\models\SoftVersionTagRule([
			'soft_ids'=>[$product->id],'tag_id'=>$tag->id,'format'=>'debian',
			'conditions'=>json_encode(['release'=>['op'=>'=','value'=>'13'],'update'=>['op'=>'<','value'=>'11']]),
		]);
		$this->assertTrue($rule->save());
		$rules = \app\models\SoftVersionTagRule::findForSoft($product->id)->with('tag')->all();
		// Два совпадения дают один тег конкретной установки.
		$this->assertEquals([$tag->id], array_keys($search->versionTags($comp->id)));
		$params['CompsSearch']['versionConditions']['debian']['release']['value'] = '13';
		// При обновлении до порога старое назначение исчезает.
		$comp->raw_soft = $raw('1.26.3-3+deb13u11');
		$this->assertTrue($comp->save(false));
		$this->assertEquals(0, $search->search($params)->totalCount);
		$this->assertSame('1.26.3-3+deb13u11', $search->versionLabel($comp->id));
		$this->assertSame([], $search->versionTags($comp->id));
		// Низкая версия есть только у Debian 12, а выпуск 13 — только у новой версии.
		$comp->raw_soft = $raw('1.22.1-9+deb12u9').','.$raw('1.26.3-3+deb13u12');
		$this->assertTrue($comp->save(false));
		$this->assertEquals(0, $search->search($params)->totalCount);
		$this->assertSame([], $search->versionTags($comp->id));
		$params['CompsSearch']['versionConditions']['debian']['release']['value'] = '12';
		$this->assertEquals(1, $search->search($params)->totalCount);
	}

	/** Полный порог dpkg одинаково применяется в фильтре и теге с учётом ОС узла. */
	public function testFullVersionOnHost()
	{
		Yii::$app->params['soft.deferred_rescan'] = false;
		$product = $this->makeSoft('^rescan-test-gpgme$');
		$raw = static fn($version)=>json_encode(['publisher'=>'', 'name'=>'rescan-test-gpgme', 'version'=>$version]);
		$comp = $this->makeComp($raw('1.14.0-1+b2'));
		$tag = new \app\models\Tags(['name'=>uniqid('rule-'),'color'=>'#ff0000']);
		$this->assertTrue($tag->save());
		$conditions = ['@os'=>['op'=>'=', 'value'=>'Debian'], '@major'=>['op'=>'=', 'value'=>'11'],
			'full'=>['op'=>'<','value'=>'1.14.0-1+deb11u1']];
		$rule = new \app\models\SoftVersionTagRule(['soft_ids'=>[$product->id],'tag_id'=>$tag->id,
			'format'=>'deb-full','conditions'=>json_encode($conditions)]);
		$this->assertTrue($rule->save());
		$params = ['CompsSearch'=>['linkedSoft_ids'=>$product->id, 'versionFormat'=>$rule->format,
			'versionConditions'=>[$rule->format=>$conditions]]];
		foreach ([
			['Debian GNU/Linux 11 (bullseye)','1.14.0-1+b2',1],
			['Debian GNU/Linux 11 (bullseye)','1.14.0-1+deb11u1',0],
			['Debian GNU/Linux 12 (bookworm)','1.14.0-1+b2',0],
			['Ubuntu 11.04','1.14.0-1+b2',0],
			['Debian GNU/Linux','1.14.0-1+b2',0],
		] as [$os,$version,$expected]) {
			$comp->os = $os;
			$comp->raw_soft = $raw($version);
			$this->assertTrue($comp->save(false));
			$search = new \app\models\CompsSearch(['scenario'=>\app\models\CompsSearch::SCENARIO_INSTALLATIONS]);
			$this->assertEquals($expected,$search->search($params)->totalCount);
			$this->assertCount($expected,$search->versionTags($comp->id));
		}
	}

	/** Проверяет имена и необязательные версии в отпечатках Windows, DPKG и RPM. */
	public function testCollectorPackageVersions()
	{
		$product = $this->makeSoft('^collector-test$');
		// В Windows версия может отсутствовать, в Linux издателем может быть сопровождающий пакета.
		$raw = '{"publisher":"", "name":"collector-test"},'
			.'{"publisher":"", "name":"collector-test", "version":"0012"},'
			.'{"publisher":"Debian maintainers","name":"collector-test","version":"1:2.0~rc1-3"},'
			.'{"publisher":"RPM vendor","name":"collector-test","version":"2:3.0-1.el9"}';
		$list = new SwList();
		$this->assertTrue($list->loadRaw($raw));
		$this->assertSame([], $list->data);
		$this->assertSame([$product->id], array_keys($list->items));
		$packages = array_values($list->items[$product->id]['packages']);
		$this->assertSame(['0012', '1:2.0~rc1-3', '2:3.0-1.el9'], array_column($packages, 'version'));
		$this->assertSame(['collector-test'], array_unique(array_column($packages, 'package')));
	}

	/** Поглощение меняет представление установки при наличии родителя на той же ОС. */
	public function testSharedComponentOnSameOs()
	{
		Yii::$app->params['soft.deferred_rescan'] = false;
		$child = $this->makeSoft('SharedComponentTest');
		$products = [];
		foreach (['ParentOneTest', 'ParentTwoTest'] as $name) {
			$product = new Soft([
				'manufacturers_id'=>$child->manufacturers_id, 'descr'=>$name,
				'items'=>$name, 'additional'=>'',
			]);
			$this->assertTrue($product->save(), print_r($product->errors, true));
			$products[] = $product;
		}
		[$first, $second] = $products;
		$child->parents_ids = [$second->id, $first->id];
		$this->assertTrue($child->save(), print_r($child->errors, true));
		$first->parents_ids = [$child->id];
		$this->assertFalse($first->validate(['parents_ids']));
		$first->parents_ids = [$first->id];
		$this->assertFalse($first->validate(['parents_ids']));

		// Лицензия покрывает компонент; расход считается по фактическим назначениям.
		$group = \app\models\LicGroups::find()->one();
		$group->soft_ids = [$child->id];
		$this->assertTrue($group->save(false));
		$used = $group->usedCount;
		$comp = $this->makeComp(static::fingerprint($child->items));
		$this->assertArrayHasKey($child->id, $comp->swList->getSoftEffective());
		$comp->raw_soft = static::fingerprint($child->items, $second->items, $first->items);
		$this->assertTrue($comp->save(false));
		$comp = Comps::findOne($comp->id);
		$this->assertContains($child->id, $comp->softHits_ids);
		$effective = $comp->swList->getSoftEffective();
		$this->assertCount(2, $effective);
		$this->assertEquals([$child->id], array_column($effective[$first->id]['components'], 'id'));
		$this->assertSame($used, \app\models\LicGroups::findOne($group->id)->usedCount);
	}

	/**
	 * Realtime-режим: скан на insert с отпечатком; сохранение без изменения
	 * отпечатка скан НЕ перезапускает; изменение отпечатка - перезапускает.
	 */
	public function testRealtimeScanOnlyWhenFingerprintChanges()
	{
		Yii::$app->params['soft.deferred_rescan'] = false;

		$soft = $this->makeSoft('RescanTestPkg');
		$comp = $this->makeComp(static::fingerprint('RescanTestPkg', 'other-package'));

		$this->assertContains($soft->id, $comp->softHits_ids,
			'на insert с отпечатком продукт должен распознаться');

		//ломаем маску продукта напрямую в БД (мимо AR-событий):
		//если следующий save запустит скан - хит пропадет
		Soft::updateAll(['items' => 'NoSuchPackageAnywhere'], ['id' => $soft->id]);

		$comp = Comps::findOne($comp->id);
		$comp->comment = 'ручная правка без отпечатка';
		$this->assertTrue($comp->save(false), print_r($comp->errors, true));
		$this->assertContains($soft->id, $comp->softHits_ids,
			'сохранение без изменения отпечатка не должно перезапускать скан');

		//а вот изменение отпечатка обязано пересканировать (и хит пропадет)
		$comp = Comps::findOne($comp->id);
		$comp->raw_soft = static::fingerprint('RescanTestPkg', 'other-package', 'new-package');
		$this->assertTrue($comp->save(false), print_r($comp->errors, true));
		$this->assertNotContains($soft->id, $comp->softHits_ids,
			'изменение отпечатка должно перезапустить скан по актуальным маскам');
	}

	/**
	 * Отложенный режим: изменение отпечатка не сканирует, а ставит задание
	 * soft_id=null (без дублей); обработчик очереди (forceRescan+silentSave,
	 * как cron comps/rescan) сканирует и чистит очередь.
	 */
	public function testDeferredModeQueuesAndCronProcesses()
	{
		Yii::$app->params['soft.deferred_rescan'] = true;

		$soft = $this->makeSoft('RescanTestPkg');
		$comp = $this->makeComp(static::fingerprint('RescanTestPkg'));

		$this->assertNotContains($soft->id, $comp->softHits_ids,
			'в отложенном режиме insert не должен сканировать');
		$this->assertCount(1, static::fullRescanQueue($comp),
			'insert с отпечатком должен поставить задание полного рескана');

		//повторный push с изменившимся отпечатком - задание не дублируется
		$comp = Comps::findOne($comp->id);
		$comp->raw_soft = static::fingerprint('RescanTestPkg', 'second-package');
		$this->assertTrue($comp->save(false), print_r($comp->errors, true));
		$this->assertCount(1, static::fullRescanQueue($comp),
			'повторное изменение отпечатка не должно плодить задания');

		//обработка очереди - как это делает yii comps/rescan
		$comp = Comps::findOne($comp->id);
		$comp->forceRescan = true;
		$this->assertTrue($comp->silentSave(), print_r($comp->errors, true));
		$this->assertContains($soft->id, $comp->softHits_ids,
			'обработчик очереди должен выполнить скан');
		$this->assertCount(0, CompsRescanQueue::find()->where(['comps_id' => $comp->id])->all(),
			'после выполненного скана очередь этой ОС должна быть очищена');
	}

	/** Повторный запрос того же продукта и полного скана после чтения ОС не теряется. */
	public function testRequeueDuringRescan(): void
	{
		Yii::$app->params['soft.deferred_rescan'] = true;
		CompsRescanQueue::deleteAll();
		$comp = $this->makeComp(self::fingerprint('queue-package'));
		Soft::rescanHosts([$comp->id], 899);
		$before = CompsRescanQueue::batch(1)[$comp->id];
		$this->assertCount(2, $before);
		$push = static function () use ($comp) {
			Soft::rescanHosts([$comp->id], 899);
			CompsRescanQueue::enqueue([$comp->id]);
		};
		$controller = new CompsController('comps', Yii::$app);
		Event::on(Comps::class, Comps::EVENT_BEFORE_VALIDATE, $push);
		try {
			$this->assertSame(ExitCode::OK, $controller->actionRescan(1));
		} finally {
			Event::off(Comps::class, Comps::EVENT_BEFORE_VALIDATE, $push);
		}
		$after = CompsRescanQueue::batch(1)[$comp->id];
		$this->assertCount(2, $after);
		$this->assertEmpty(array_intersect($before, $after));
		$this->assertSame(ExitCode::OK, $controller->actionRescan(1));
		$this->assertSame([], CompsRescanQueue::batch(1));
	}

	/** Отказ silentSave оставляет задание, но даёт следующей ОС пройти первой. */
	public function testFailedRescanGoesToTail(): void
	{
		Yii::$app->params['soft.deferred_rescan'] = true;
		CompsRescanQueue::deleteAll();
		$comp = $this->makeComp(self::fingerprint('queue-package'));
		CompsRescanQueue::enqueue([3]);
		$reject = static function ($event) {
			$event->isValid = false;
		};
		$controller = new CompsController('comps', Yii::$app);
		Event::on(Comps::class, Comps::EVENT_BEFORE_VALIDATE, $reject);
		try {
			$this->assertSame(ExitCode::UNSPECIFIED_ERROR, $controller->actionRescan(1));
		} finally {
			Event::off(Comps::class, Comps::EVENT_BEFORE_VALIDATE, $reject);
		}
		$this->assertEquals([3, $comp->id], array_keys(CompsRescanQueue::batch(2)));
		$this->assertSame(ExitCode::OK, $controller->actionRescan(2));
		$this->assertSame([], CompsRescanQueue::batch(1));
	}

	/**
	 * Отложенный режим: ручная правка ОС без изменения отпечатка/паспорта
	 * не сканирует и не ставит заданий; правка паспорта (soft_ids) - ставит.
	 */
	public function testDeferredModeManualEditsQueueOnlyOnPassportChange()
	{
		Yii::$app->params['soft.deferred_rescan'] = true;

		$soft = $this->makeSoft('RescanTestPkg');
		$comp = $this->makeComp(null);
		$this->assertCount(0, static::fullRescanQueue($comp),
			'insert без отпечатка не должен ставить заданий');

		$comp = Comps::findOne($comp->id);
		$comp->comment = 'ручная правка';
		$this->assertTrue($comp->save(false), print_r($comp->errors, true));
		$this->assertCount(0, static::fullRescanQueue($comp),
			'правка полей без отпечатка/паспорта не должна ставить заданий');

		//правка паспортного ПО влияет на softHits - должна ставить задание
		$comp = Comps::findOne($comp->id);
		$comp->soft_ids = [$soft->id];
		$this->assertTrue($comp->save(false), print_r($comp->errors, true));
		$this->assertCount(1, static::fullRescanQueue($comp),
			'правка паспорта (soft_ids) должна ставить задание рескана');
	}

	/**
	 * Отложенный режим: сохранение С валидацией без изменения паспорта не должно
	 * ставить заданий. Регрессия: EachValidator переприсваивает soft_ids при
	 * validate(), LinkerBehavior помечает атрибут dirty без сравнения значений -
	 * любой валидируемый save (в т.ч. REST PUT одного external_links от
	 * zabbix-синхронизации) ставил холостой полный рескан.
	 */
	public function testDeferredModeValidatedSaveWithoutPassportChangeDoesNotQueue()
	{
		Yii::$app->params['soft.deferred_rescan'] = true;

		$soft = $this->makeSoft('RescanTestPkg');
		$comp = $this->makeComp(null);

		//заполняем паспорт (реальное изменение - задание ставится штатно) и чистим очередь
		$comp = Comps::findOne($comp->id);
		$comp->soft_ids = [$soft->id];
		$this->assertTrue($comp->save(false), print_r($comp->errors, true));
		foreach (CompsRescanQueue::find()->where(['comps_id' => $comp->id])->all() as $queue) {
			$queue->delete();
		}

		//сохранение с валидацией без правки паспорта (кейс PUT external_links)
		$comp = Comps::findOne($comp->id);
		$comp->comment = 'правка не связанная с паспортом';
		$this->assertTrue($comp->save(), print_r($comp->errors, true));
		$this->assertCount(0, static::fullRescanQueue($comp),
			'валидируемое сохранение без изменения паспорта не должно ставить заданий');

		//присваивание того же набора (эхо всего объекта в PUT) - тоже не изменение
		$comp = Comps::findOne($comp->id);
		$comp->soft_ids = [(string)$soft->id];
		$this->assertTrue($comp->save(), print_r($comp->errors, true));
		$this->assertCount(0, static::fullRescanQueue($comp),
			'присваивание неизменившегося набора soft_ids не должно ставить заданий');

		//а реальное изменение набора - ставит
		$soft2 = new Soft();
		$soft2->setAttributes([
			'manufacturers_id' => $soft->manufacturers_id,
			'descr' => 'rescan-test-product-2',
			'items' => 'RescanTestPkg2',
			'additional' => '',
		], false);
		$this->assertTrue($soft2->save(false), print_r($soft2->errors, true));

		$comp = Comps::findOne($comp->id);
		$comp->soft_ids = [$soft->id, $soft2->id];
		$this->assertTrue($comp->save(), print_r($comp->errors, true));
		$this->assertCount(1, static::fullRescanQueue($comp),
			'реальное изменение паспорта должно ставить задание рескана');
	}
}
