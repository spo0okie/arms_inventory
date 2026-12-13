<?php

namespace tests\unit\models;

use app\generation\ModelFactory;
use app\helpers\ModelHelper;
use app\models\base\HistoryReader;
use app\models\CompsHistory;
use app\models\Domains;
use app\models\HistoryModel;
use app\models\Services;
use app\models\ServicesHistory;
use app\models\Users;
use app\tests\_support\GridQueryCountTrait;
use Codeception\Test\Unit;
use Yii;
use yii\data\ArrayDataProvider;
use yii\db\Transaction;

/** Проверяет чтение связанных записей журналов на тестовой БД и стоимость подготовки страницы. */
class HistoryGridTest extends Unit
{
	use GridQueryCountTrait;

	private Transaction $transaction;

	/** Фабрика и штатная запись истории работают внутри одной транзакции. */
	protected function _before(): void
	{
		$this->transaction=Yii::$app->db->beginTransaction();
	}

	/** Откатываем в том числе журнал и обратные связи. */
	protected function _after(): void
	{
		$this->transaction->rollBack();
	}

	/** Перебираем журналы через мастер-модели, включая модули и общие журналы нескольких классов. */
	private function journals(): array
	{
		$journals=[];
		foreach (ModelHelper::getModelClasses() as $class) {
			if ($journal=$class::instance()->getHistoryClass()) $journals[$journal]=$journal;
		}
		$this->assertNotEmpty($journals);
		return $journals;
	}

	/** Воспроизводим применение раскладки DynaGrid к готовой странице. */
	private function prepare(array $rows,array $visible,string $columnsMode='all'): void
	{
		$instance=new $rows[0]();
		$dataProvider=new ArrayDataProvider(['allModels'=>$rows,'pagination'=>false]);
		$columns=require Yii::getAlias('@app/views/history/columns.php');
		foreach ($visible as $key) {
			$this->assertArrayHasKey($key,$columns);
			if (isset($columns[$key]['preparePage'])) $columns[$key]['preparePage']($rows);
		}
	}

	/** В режиме всех колонок встречаются и старые поля, которых уже нет у мастер-модели. */
	public function testEveryJournalColumnHasType(): void
	{
		$missing=[];
		foreach ($this->journals() as $class) {
			$row=new $class();
			foreach (array_diff($row->attributes(),['id','master_id','changed_attributes']) as $field) {
				try {
					$row->getAttributeTypeClass($field);
				} catch (\Throwable $e) {
					$missing[]=$class.'::'.$field;
				}
			}
		}
		$this->assertSame([],$missing);
	}

	/** У вновь созданного объекта ещё может не быть записей об изменениях. */
	public function testChangedColumnsWithoutRows(): void
	{
		$instance=new ServicesHistory();
		$dataProvider=new ArrayDataProvider(['allModels'=>[]]);
		$columnsMode='changed';
		$columns=require Yii::getAlias('@app/views/history/columns.php');
		$this->assertArrayHasKey('updated_at',$columns);
	}

	/** Пустая одиночная ссылка даёт null, пустая коллекция даёт массив без SQL во всех журналах. */
	public function testEmptyLinksAcrossJournals(): void
	{
		$queries=[];
		foreach ($this->journals() as $class) {
			$row=new $class(['updated_at'=>'2020-01-01 00:00:00']);
			$fields=array_filter($row->attributes(),[$row,'attributeIsLink']);
			foreach ($fields as $field) {
				if (str_ends_with($field,'_ids')) $row->$field=', ,';
				// Чтение схемы и инициализация моделей не входят в проверку запросов за данными.
				$target=$row->attributeLinkClass($field);
				$target::getTableSchema();
				if ($history=$target::instance()->getHistoryClass()) $history::getTableSchema();
			}
			$count=$this->queryCount(function () use ($row,$fields) {
				foreach ($fields as $field) {
					$this->assertSame(str_ends_with($field,'_ids') ? [] : null,$row->fetchLinks($field));
				}
			});
			if ($count) $queries[$class]=$count;
		}
		$this->assertSame([],$queries);
	}

	/** Для проверок границ времени фиксируем дату только у сгенерированной записи журнала. */
	private function service(string $name,string $date): Services
	{
		$service=ModelFactory::create(Services::class,['empty'=>true,'overrides'=>[
			'name'=>uniqid($name),'archived'=>0,'is_service'=>1,
		]]);
		ServicesHistory::updateAll(['updated_at'=>$date],['master_id'=>$service->id]);
		return $service;
	}

	/** Та же ссылка встречается в двух колонках, в разном порядке и на разных датах. */
	public function testVersionsFallbackAndOrder(): void
	{
		$early='2019-01-01 00:00:00';
		$first='2020-01-01 00:00:00';
		$last='2020-01-02 00:00:00';
		$a=$this->service('A',$first);
		$b=$this->service('B',$first);
		$oldName=$a->name;
		foreach (['intermediate','latest'] as $name) {
			$a->name=uniqid($name);
			$this->assertTrue($a->save(false));
			// Две версии в одну секунду различаются по ID записи журнала.
			ServicesHistory::findLast($a->id)->updateAttributes(['updated_at'=>$last]);
		}
		$missing=1+(int)Services::find()->max('id')+(int)ServicesHistory::find()->max('master_id');
		$rows=[];
		foreach ([$last,$first,$early] as $i=>$date) {
			$rows[]=new CompsHistory(['id'=>3-$i,'updated_at'=>$date,'platform_id'=>$a->id,
				'services_ids'=>" $b->id,,$a->id, ,$missing,$b->id,",'changed_attributes'=>'services_ids,platform_id']);
		}
		$this->assertEquals([$b->id,$a->id,$missing,$b->id],$rows[0]->fetchLinkIds('services_ids'));
		$this->prepare($rows,['services_ids','platform_id'],'changed');
		$this->assertSame(0,$this->queryCount(function () use ($rows,$oldName,$a,$b,$missing) {
			foreach ($rows as $i=>$row) {
				$linked=$row->fetchLinks('platform_id');
				$this->assertInstanceOf($i===2 ? Services::class : ServicesHistory::class,$linked);
				$this->assertSame($i===1 ? $oldName : $a->name,$linked->name);
				$this->assertSame([$b->name,$linked->name,$b->name],array_column($row->services,'name'));
				// Карточка изменений использует тот же результат, в том числе для отсутствующего объекта.
				$this->assertNull($row->fetchLinkOnRecordDate('services_ids',$missing));
			}
		}));
	}

	/** Текущие объекты без класса истории также загружаются пачкой независимо от дат. */
	public function testCurrentOnlyAndHiddenColumn(): void
	{
		$rows=[];
		foreach (range(1,4) as $i) {
			$domain=ModelFactory::create(Domains::class,['empty'=>true]);
			$rows[]=new CompsHistory(['id'=>$i,'updated_at'=>"2020-01-0$i 00:00:00",'domain_id'=>$domain->id]);
		}
		$this->prepare($rows,['updated_by']);
		$this->assertSame(0,$this->queryCount(fn()=>$this->prepare($rows,['updated_by'])));
		$this->assertSame(1,$this->queryCount(function () use ($rows) {
			$this->prepare($rows,['domain_id']);
			foreach ($rows as $row) $this->assertEquals($row->domain_id,$row->fetchLinks('domain_id')->id);
		}));
	}

	/** Рост числа связанных ID и версий на странице не должен добавлять запрос на каждую пару. */
	public function testPageQueryGrowth(): void
	{
		$rows=[];
		foreach (range(1,8) as $i) {
			$service=$this->service('Service','2020-01-01 00:00:00');
			$rows[]=new CompsHistory(['id'=>$i,'updated_at'=>"2020-01-0$i 00:00:00",'services_ids'=>(string)$service->id]);
		}
		$read=function (array $page) {
			$this->prepare($page,['services_ids'],'non-empty');
			foreach ($page as $row) $this->assertCount(1,$row->fetchLinks('services_ids'));
		};
		// Прогреваем только метаданные. Каждую страницу открываем на новых объектах.
		$read([clone $rows[0]]);
		$small=$this->queryCount(fn()=>$read([clone $rows[0]]));
		$pair=$this->queryCount(fn()=>$read([clone $rows[0],clone $rows[1]]));
		$large=$this->queryCount(fn()=>$read($rows));
		// Для одного момента не нужен отдельный запрос за номерами версий.
		$this->assertSame(1,$small);
		$this->assertSame($pair,$large);
		$this->assertLessThanOrEqual(2,$large);
		foreach ($rows as $row) $row->updated_at='2020-01-08 00:00:00';
		$this->assertSame(1,$this->queryCount(fn()=>$read($rows)));
	}

	/** Повторные обращения из вложенного шаблона используют дату самой найденной версии. */
	public function testNestedLinksAndPageIsolation(): void
	{
		$first='2020-01-01 00:00:00';
		$last='2020-01-02 00:00:00';
		$parent=$this->service('Parent',$first);
		$child=$this->service('Child',$first);
		ServicesHistory::findLast($child->id)->updateAttributes(['parent_id'=>$parent->id]);
		$oldName=$parent->name;
		$parent->name=uniqid('New');
		$this->assertTrue($parent->save(false));
		ServicesHistory::findLast($parent->id)->updateAttributes(['updated_at'=>$last]);
		$row=new CompsHistory(['updated_at'=>$last,'services_ids'=>(string)$child->id]);
		$this->prepare([$row],['services_ids']);
		$this->assertSame($oldName,$row->services[0]->parentService->name);
		$this->assertSame(0,$this->queryCount(function () use ($row,$oldName) {
			$this->assertSame($oldName,$row->services[0]->parentService->name);
		}));
		// Следующий рендер в том же процессе видит изменения в БД.
		$version=ServicesHistory::findLast($child->id);
		$version->updateAttributes(['name'=>uniqid('Corrected')]);
		$this->prepare([$row],['services_ids']);
		$this->assertSame($version->name,$row->services[0]->name);
	}

	/** Шаблон связанного объекта может раскрыть ещё один список из нескольких ссылок. */
	public function testNestedCollection(): void
	{
		$date='2020-01-01 00:00:00';
		$source=$this->service('Source',$date);
		$ids=[];
		for ($i=0;$i<5;$i++) $ids[]=$this->service('Dependency',$date)->id;
		ServicesHistory::findLast($source->id)->updateAttributes(['depends_ids'=>implode(',',$ids)]);
		$row=new CompsHistory(['updated_at'=>$date,'services_ids'=>(string)$source->id]);
		$this->prepare([$row],['services_ids']);
		$link=$row->services[0];
		$this->assertSame(1,$this->queryCount(function () use ($link,$ids) {
			$this->assertEquals($ids,array_column($link->fetchLinks('depends_ids'),'master_id'));
		}));
	}

	/** У нескольких моментов до первой версии один и тот же текущий объект или один пропуск. */
	public function testRepeatedFallbackForCardLinks(): void
	{
		$service=$this->service('Late','2021-01-01 00:00:00');
		$rows=[];
		foreach (range(1,2) as $i) $rows[]=new CompsHistory(['updated_at'=>"2020-01-0$i 00:00:00"]);
		// Как в карточках, сначала известна только страница, ссылки читаются по мере вывода изменений.
		$this->prepare($rows,['updated_by']);
		$this->assertSame(3,$this->queryCount(function () use ($rows,$service) {
			foreach ($rows as $row) {
				$current=$row->fetchLinkOnRecordDate('services_ids',$service->id);
				$this->assertInstanceOf(Services::class,$current);
				$this->assertSame($service->name,$current->name);
			}
		}));
	}

	/** Карточка удалённой связи показывает имя на дату предыдущей версии и номер неизвестного объекта. */
	public function testRemovedLinksInCard(): void
	{
		$first='2020-01-01 00:00:00';
		$last='2020-01-02 00:00:00';
		$service=$this->service('Removed',$first);
		$oldName=$service->name;
		$service->name=uniqid('After');
		$this->assertTrue($service->save(false));
		ServicesHistory::findLast($service->id)->updateAttributes(['updated_at'=>$last]);
		$missing=1+(int)Services::find()->max('id')+(int)ServicesHistory::find()->max('master_id');
		$row=new CompsHistory(['updated_at'=>$last,'changed_attributes'=>'services_ids','services_ids'=>'']);
		$row->setPreviousRecord(new CompsHistory(['updated_at'=>$first,'services_ids'=>"$service->id,$missing"]));
		(new HistoryReader())->prepare([$row]);
		$html=Yii::$app->view->renderFile(Yii::getAlias('@app/views/history/card.php'),['model'=>$row]);
		$this->assertStringContainsString($oldName,$html);
		$this->assertStringNotContainsString($service->name,$html);
		$this->assertStringContainsString('#'.$missing,$html);
	}

	/** Автор определяется по логину. Учитываем и ненайденного автора. */
	public function testJournalAuthors(): void
	{
		$user=ModelFactory::create(Users::class,['empty'=>true,'overrides'=>['Login'=>uniqid('author')]]);
		$rows=[];
		$unknown=uniqid('missing');
		foreach ([$user->Login,$unknown,$user->Login,$unknown] as $login) $rows[]=new ServicesHistory(['updated_by'=>$login]);
		$this->prepare($rows,['updated_by']);
		$read=function () use ($user,$rows) {
			foreach ($rows as $i=>$row) $this->assertEquals($i%2 ? null : $user->id,$row->getUpdatedByUser()?->id);
		};
		$read();
		$this->assertSame(0,$this->queryCount($read));
	}
}
