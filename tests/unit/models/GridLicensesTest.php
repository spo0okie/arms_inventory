<?php

namespace tests\unit\models;

use app\components\DynaGridWidget;
use app\generation\ModelFactory;
use app\models\base\ArmsModel;
use app\models\Comps;
use app\models\LicGroups;
use app\models\LicItems;
use app\models\LicKeys;
use app\models\LicKeysSearch;
use app\models\links\LicKeysInUsers;
use app\models\Services;
use app\models\Techs;
use app\models\Users;
use app\tests\_support\GridQueryCountTrait;
use Codeception\Test\Unit;
use Yii;
use yii\base\Event;

/** Проверяет выдачу лицензий, объём загружаемых данных и смысл счётчиков. */
class GridLicensesTest extends Unit
{
	use GridQueryCountTrait;

	private $transaction;
	private array $items=[];
	private array $keys=[];
	private $record;

	/** Фиксируем создание моделей даже тогда, когда число SQL не зависит от размера страницы. */
	protected function _before(): void
	{
		$this->transaction=Yii::$app->db->beginTransaction();
		$this->record=function(Event $event) {
			if ($event->sender instanceof LicItems) $this->items[]=$event->sender->id;
			else $this->keys[]=$event->sender->id;
		};
		foreach ([LicItems::class,LicKeys::class] as $class) Event::on($class,$class::EVENT_AFTER_FIND,$this->record);
	}

	/** Исключаем влияние кэша и временных записей на последующие тесты. */
	protected function _after(): void
	{
		foreach ([LicItems::class,LicKeys::class] as $class) Event::off($class,$class::EVENT_AFTER_FIND,$this->record);
		$this->transaction->rollBack();
		$this->resetLoads();
	}

	/** Сравниваем страницы при одинаковом состоянии кэшей. */
	private function resetLoads(): void
	{
		ArmsModel::flushCountsCaches();
		LicItems::invalidateAllItemsCache();
		LicKeys::invalidateAllItemsCache();
		$this->items=$this->keys=[];
	}

	/** Создаёт запись фабрикой, сохраняя только существенные для сценария поля. */
	private function createRow(string $class,array $values=[]): ArmsModel
	{
		return ModelFactory::create($class,['empty'=>true,'overrides'=>$values]);
	}

	/** Группа без закупок и соседняя группа не должны приводить к загрузке всего справочника. */
	public function testGroupCounters(): void
	{
		$user=$this->createRow(Users::class);
		$other=$this->createRow(LicGroups::class);
		$this->createRow(LicItems::class,['lic_group_id'=>$other->id]);
		$group=$this->createRow(LicGroups::class,['users_ids'=>[$user->id]]);
		$empty=$this->createRow(LicGroups::class);
		$base=['lic_group_id'=>$group->id,'count'=>7,'users_ids'=>[$user->id]];
		$active=$this->createRow(LicItems::class,$base);
		$past=$this->createRow(LicItems::class,$base+['active_to'=>'2001-01-01']);
		$future=$this->createRow(LicItems::class,$base+['active_from'=>'2100-01-01']);
		foreach ([$active,$past,$future] as $item) {
			$this->createRow(LicKeys::class,['lic_items_id'=>$item->id,'users_ids'=>[$user->id]]);
		}

		foreach ([['itemsCount'],['keysCount'],['itemsCount','keysCount'],['keysCount','itemsCount']] as $visible) {
			$rows=[LicGroups::findOne($group->id),LicGroups::findOne($empty->id)];
			$this->resetLoads();
			$columns=$this->prepareGridColumns('views/lic-groups',$rows,$visible);
			// Прямое назначение группы, назначение активной закупки и один занятый ключ.
			foreach ($visible as $name) {
				$this->assertSame($name==='itemsCount'?'1/3':'3/7',$columns[$name]['value']($rows[0]));
				$this->assertSame('0/0',$columns[$name]['value']($rows[1]));
				$columns[$name]['contentOptions']($rows[0]);
			}
			$this->assertEqualsCanonicalizing([$active->id,$past->id,$future->id],$this->items);
			$this->assertSame([],$this->keys);
		}
	}

	/** Один ключ с тремя видами назначения считается один раз, свободный не расходует лицензию. */
	public function testStatusBatch(): void
	{
		$user=$this->createRow(Users::class);
		$comp=$this->createRow(Comps::class);
		$arms=[$this->createRow(Techs::class)->id,$this->createRow(Techs::class)->id];
		$ids=[];
		for ($i=0;$i<10;$i++) {
			$item=$this->createRow(LicItems::class,['count'=>8,'comps_ids'=>[$comp->id]]);
			$ids[]=$item->id;
			$this->createRow(LicKeys::class,['lic_items_id'=>$item->id]);
			$this->createRow(LicKeys::class,['lic_items_id'=>$item->id,'users_ids'=>[$user->id]]);
			$this->createRow(LicKeys::class,[
				'lic_items_id'=>$item->id,'arms_ids'=>$arms,'users_ids'=>[$user->id],'comps_ids'=>[$comp->id],
			]);
		}
		$queries=[];
		foreach ([1,10] as $size) {
			$rows=LicItems::findAll(array_slice($ids,0,$size));
			$this->resetLoads();
			$queries[]=$this->queryCount(function () use ($rows) {
				$this->prepareGridColumns('views/lic-items',$rows,['status']);
				foreach ($rows as $row) {
					$this->assertSame('бессрочная [3/8]',$row->status);
					$this->assertEquals(2,$row->keyArmsCount);
				}
			});
			$this->assertSame([],$this->keys);
		}
		$this->assertSame($queries[0],$queries[1]);
	}

	/** Подстановка названия сервиса нужна в форме, но чтение метаданных таблицы не требует SQL. */
	public function testServicePlaceholder(): void
	{
		$service=$this->createRow(Services::class);
		$group=$this->createRow(LicGroups::class,['services_id'=>$service->id]);
		$item=new LicItems(['lic_group_id'=>$group->id]);
		$this->assertSame(0,$this->queryCount(static fn()=>$item->attributeData()));
		$this->assertSame($service->name.' (из типа лиц.)',$item->getAttributePlaceholder('services_id'));
		$this->assertSame('Не относится ни к какому сервису',(new LicItems())->getAttributePlaceholder('services_id'));
	}

	/** Группа закупки нужна только для видимой колонки с её названием. */
	public function testPurchaseColumn(): void
	{
		$item=$this->createRow(LicItems::class);
		$rows=[LicItems::findOne($item->id)];
		$this->prepareGridColumns('views/lic-items',$rows,['descr']);
		$this->assertFalse($rows[0]->isRelationPopulated('licGroup'));
		$this->prepareGridColumns('views/lic-items',$rows,['lic_group_id']);
		$this->assertTrue($rows[0]->isRelationPopulated('licGroup'));
	}

	/** Фильтр закупки работает независимо от раскладки, JOIN для показа не нужен. */
	public function testKeyFilterAndLayout(): void
	{
		$group=$this->createRow(LicGroups::class);
		$item=$this->createRow(LicItems::class,['lic_group_id'=>$group->id]);
		$key=$this->createRow(LicKeys::class,['lic_items_id'=>$item->id]);
		$search=new LicKeysSearch();
		$provider=$search->search([],['key_text']);
		$this->assertStringNotContainsString(' JOIN ',$provider->query->createCommand()->sql);
		$hidden=$search->search([$search->formName()=>['lic_item'=>$group->descr.' / '.$item->descr]],['key_text']);
		$found=$hidden->query->andWhere(['lic_keys.id'=>$key->id])->one();
		$this->assertNotNull($found);
		$this->assertFalse($found->isRelationPopulated('licItem'));
		$missing=$search->search([$search->formName()=>['lic_item'=>uniqid('missing-')]],['key_text']);
		$this->assertFalse($missing->query->andWhere(['lic_keys.id'=>$key->id])->exists());
		$shown=(new LicKeysSearch())->search([],['lic_item'])->query->andWhere(['lic_keys.id'=>$key->id])->one();
		$this->assertTrue($shown->isRelationPopulated('licItem'));
		$this->assertTrue($shown->licItem->isRelationPopulated('licGroup'));
	}

	/** В связанных колонках сотрудников нет поискового провайдера UsersSearch. */
	public function testEmployeeLicenses(): void
	{
		$user=$this->createRow(Users::class);
		$item=$this->createRow(LicItems::class,['users_ids'=>[$user->id]]);
		$row=Users::findOne($user->id);
		$this->prepareGridColumns('views/users',[$row],['lics']);
		$this->assertSame(0,$this->queryCount(function () use ($row,$item) {
			$this->assertEquals($item->id,$row->lics[0]->id);
			$this->assertEquals($item->lic_group_id,$row->lics[0]->licGroup->id);
		}));
	}

	/** Две строки привязки одного пользователя занимают две страницы, но дают единицу в заголовке. */
	public function testLinkPagination(): void
	{
		$user=$this->createRow(Users::class);
		$key=$this->createRow(LicKeys::class,['users_ids'=>[$user->id]]);
		// В старых данных встречаются повторы. У каждой записи собственные ID и комментарий.
		Yii::$app->db->createCommand()->insert(LicKeysInUsers::tableName(),[
			'lic_keys_id'=>$key->id,'users_id'=>$user->id,'comment'=>'Второе назначение',
		])->execute();
		$id=Yii::$app->db->getLastInsertID();
		$request=Yii::$app->request;
		$params=$request->queryParams;
		$prev=Yii::$app->controller;
		$viewParams=Yii::$app->view->params;
		$loaded=[];
		// В тестовой раскладке есть также все лицензии пользователя. Проверяем владельца именно привязки.
		$owner=null;
		$readOwner=static function(Event $event) use (&$owner) {
			if ($event->sender->id==='lic-keys-users') {
				$owner=$event->sender->dataProvider->getModels()[0]->lic;
			}
		};
		$record=static function(Event $event) use (&$loaded) { $loaded[]=$event->sender->id; };
		Event::on(DynaGridWidget::class,DynaGridWidget::EVENT_AFTER_RUN,$readOwner);
		Event::on(LicKeysInUsers::class,LicKeysInUsers::EVENT_AFTER_FIND,$record);
		try {
			[$controller]=Yii::$app->createController('lic-keys/view');
			Yii::$app->controller=$controller;
			$controller->action=$controller->createAction('view');
			$request->setQueryParams(['lic-keys-users-page'=>2,'lic-keys-users-per-page'=>1]);
			$this->resetLoads();
			$controller->renderPartial('view',['model'=>$key]);
			$tab=$controller->view->params['navTabs'][0];
			$this->assertSame('Привязки к пользователям 1',trim(strip_tags($tab['label'])));
			$this->assertEquals([$id],$loaded);
			$this->assertSame($key,$owner);
			$this->assertStringContainsString('users/view?id='.$user->id,$tab['content']);
			$this->assertStringContainsString('data-key="'.$id.'"',$tab['content']);
			$this->assertStringContainsString('lic-keys/unlink?id='.$key->id,$tab['content']);
			$this->assertStringContainsString('Второе назначение',$tab['content']);
		} finally {
			Event::off(DynaGridWidget::class,DynaGridWidget::EVENT_AFTER_RUN,$readOwner);
			Event::off(LicKeysInUsers::class,LicKeysInUsers::EVENT_AFTER_FIND,$record);
			Yii::$app->view->params=$viewParams;
			$request->setQueryParams($params);
			Yii::$app->controller=$prev;
		}
	}

	/** Заголовок учитывает все ключи, вторая страница создаёт только модель выбранного ключа. */
	public function testKeyTabPagination(): void
	{
		$item=$this->createRow(LicItems::class);
		$keys=[];
		for ($i=0;$i<3;$i++) $keys[]=$this->createRow(LicKeys::class,['lic_items_id'=>$item->id])->id;
		$request=Yii::$app->request;
		$params=$request->queryParams;
		$prev=Yii::$app->controller;
		$viewParams=Yii::$app->view->params;
		try {
			[$controller]=Yii::$app->createController('lic-items/view');
			Yii::$app->controller=$controller;
			$controller->action=$controller->createAction('view');
			$request->setQueryParams(['lic-items-keys-page'=>2,'lic-items-keys-per-page'=>1]);
			$this->resetLoads();
			$controller->renderPartial('view',['model'=>LicItems::findOne($item->id)]);
			$tab=$controller->view->params['navTabs'][0];
			$this->assertSame('lic-items',$tab['id']);
			$this->assertStringContainsString('3',strip_tags($tab['label']));
			$this->assertEquals([$keys[1]],$this->keys);
			$this->assertStringContainsString('data-key="'.$keys[1].'"',$tab['content']);
		} finally {
			Yii::$app->view->params=$viewParams;
			$request->setQueryParams($params);
			Yii::$app->controller=$prev;
		}
	}
}
