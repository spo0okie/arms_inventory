<?php

namespace tests\unit\models;

use app\controllers\TechsController;
use app\generation\ModelFactory;
use app\models\CompsSearch;
use app\models\HwList;
use app\models\Manufacturers;
use app\models\ManufacturersDict;
use app\tests\_support\GridModelCounter;
use app\tests\_support\GridQueryCountTrait;
use Codeception\Test\Unit;
use ReflectionClass;
use Yii;

/** Справочники нужны при распознавании отпечатков, но не при сборке любого списка. */
class GridCatalogLoadingTest extends Unit
{
	use GridQueryCountTrait;

	private array $saved=[];

	/** Начинаем с холодного кэша независимо от порядка тестов в процессе. */
	protected function _before(): void
	{
		foreach ([Manufacturers::class=>['all_items','names_cache'],ManufacturersDict::class=>['cache','cacheComplete']] as $class=>$fields) {
			$reflection=new ReflectionClass($class);
			foreach ($fields as $field) {
				$this->saved[$class][$field]=$reflection->getStaticPropertyValue($field);
				$reflection->setStaticPropertyValue($field,$reflection->getDefaultProperties()[$field]);
			}
		}
	}

	/** Восстанавливаем словари других тестов, включая отрицательные результаты поиска. */
	protected function _after(): void
	{
		foreach ($this->saved as $class=>$fields) {
			$reflection=new ReflectionClass($class);
			foreach ($fields as $field=>$value) $reflection->setStaticPropertyValue($field,$value);
		}
	}

	/** Каталог колонок ПО не должен читать весь справочник для подписи одного продукта. */
	public function testSoftwareColumns(): void
	{
		$this->assertSame(0,$this->queryCount(fn()=>$this->prepareGridColumns('views/soft',[],[])));
	}

	/** Фильтры по сырым данным ОС выполняются без распознавания названий. */
	public function testOsSearch(): void
	{
		(new CompsSearch())->search(['CompsSearch'=>['raw_hw'=>'cpu']]);
		$this->assertDictionaryCold();
	}

	/** Переключение на АРМ меняет отбор до рендера, колонки ещё не запрашивали отпечатки. */
	public function testWorkstationSearch(): void
	{
		$controller=new class('techs',Yii::$app) extends TechsController {
			/** Останавливаем действие на границе между поиском и выводом ячеек. */
			public function render($view,$params=[]) { return $params['dataProvider']; }
		};
		$original=Yii::$app->request->queryParams;
		try {
			Yii::$app->request->setQueryParams([]);
			$controller->actionArms();
			$this->assertDictionaryCold();
		} finally {
			Yii::$app->request->setQueryParams($original);
		}
	}

	/** Первое обращение после поиска должно само прочесть словарь одним запросом. */
	private function assertDictionaryCold(): void
	{
		ManufacturersDict::getTableSchema();
		$this->assertSame(1,$this->queryCount([ManufacturersDict::class,'initCache']));
	}

	/** Один запрос на словарь, повторный прогрев и промахи не обращаются к БД. */
	public function testDictionaryLookup(): void
	{
		$transaction=Yii::$app->db->beginTransaction();
		try {
			$word=uniqid('Тест');
			$alias=ModelFactory::create(ManufacturersDict::class,['empty'=>true,'overrides'=>['word'=>$word]]);
			$loaded=GridModelCounter::measure(function () use ($alias,$word) {
				$hardware=new HwList();
				$raw=json_encode(['motherboard'=>['manufacturer'=>mb_strtoupper($word),'product'=>'Board','serial'=>'ABC']]);
				// Распознавание нескольких отпечатков делит один словарь.
				$this->assertSame(1,$this->queryCount(static function () use ($hardware,$raw) {
					$hardware->loadRaw($raw);
					(new HwList())->loadRaw($raw);
				}));
				$this->assertEquals($alias->manufacturers_id,reset($hardware->items)->manufacturer_id);
				$this->assertSame(0,$this->queryCount(function () use ($word,$alias) {
					$this->assertEquals($alias->manufacturers_id,ManufacturersDict::fetchManufacturer(mb_strtoupper($word)));
					$this->assertNull(ManufacturersDict::fetchManufacturer($word.'missing'));
				}));
			});
			$this->assertArrayNotHasKey(ManufacturersDict::class,$loaded);
		} finally {
			$transaction->rollBack();
		}
	}
}
