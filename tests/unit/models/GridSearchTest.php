<?php

namespace tests\unit\models;

use app\models\AclsSearch;
use app\models\ContractsSearch;
use app\models\MaintenanceJobsSearch;
use app\models\ManufacturersDictSearch;
use Codeception\Test\Unit;
use Yii;

/** Условия фильтров и сортировки должны выполняться до чтения страницы. */
class GridSearchTest extends Unit
{
	/** Название из цифр и прежний параметр ID задают два независимых ограничения. */
	public function testManufacturerNameAndId(): void
	{
		$search=new ManufacturersDictSearch();
		// CTE дают контролируемые строки только этому SELECT. У записи с ID 123 другое название.
		$byName=['manufacturerName'=>'123'];
		$byId=['manufacturers_id'=>'123'];
		foreach ([[$byName,[4]],[$byId,[5]],[$byName+$byId,[]]] as [$input,$expected]) {
			$provider=(new ManufacturersDictSearch())->search([$search->formName()=>$input],[]);
			$provider->query
				->withQuery('SELECT 4 AS id,42 AS manufacturers_id UNION ALL SELECT 5,123','manufacturers_dict')
				->withQuery("SELECT 42 AS id,'123' AS name UNION ALL SELECT 123,'Other'",'manufacturers');
			$this->assertEmpty($provider->query->with);
			$this->assertSame(count($expected),$provider->totalCount);
			$this->assertEquals($expected,$provider->getKeys());
		}
	}

	/** При сортировке скрытой колонки JOIN нужен только в SQL, модели производителей не нужны. */
	public function testManufacturerOrder(): void
	{
		$request=Yii::$app->request;
		$params=$request->queryParams;
		try {
			$request->setQueryParams(['sort'=>'-manufacturers_id']);
			$provider=(new ManufacturersDictSearch())->search($request->queryParams,[]);
			$this->assertSame(['manufacturers.name'=>SORT_DESC,'manufacturers_dict.id'=>SORT_ASC],$provider->sort->orders);
			$this->assertEmpty($provider->query->with);
			// Две строки одного производителя должны остаться в порядке их ключей.
			$provider->query
				->withQuery('SELECT 9 AS id,1 AS manufacturers_id UNION ALL SELECT 7,1 UNION ALL SELECT 1,2','manufacturers_dict')
				->withQuery("SELECT 1 AS id,'Beta' AS name UNION ALL SELECT 2,'Alpha'",'manufacturers');
			$provider->pagination->pageSize=2;
			$this->assertEquals([7,9],$provider->getKeys());
		} finally {
			$request->setQueryParams($params);
		}
	}

	/** Два подходящих субъекта одного ACL не должны вытеснить второй ACL со следующей страницы. */
	public function testSubjectPages(): void
	{
		$search=new AclsSearch();
		$provider=$search->search([$search->formName()=>['subjects'=>"O'Brien",'archived'=>1]],[]);
		// Отрицательные ID привязок исключают совпадения с реальными субъектами в связанных таблицах.
		$provider->query
			->withQuery('SELECT 1 AS id UNION ALL SELECT 2 UNION ALL SELECT 3','acls')
			->withQuery("SELECT -1 AS id,1 AS acls_id,'O''Brien' AS comment UNION ALL SELECT -2,1,'O''Brien'
				UNION ALL SELECT -3,2,'O''Brien' UNION ALL SELECT -4,3,'other'",'aces');
		$this->assertContains("%O'Brien%",$provider->query->createCommand()->params);
		$provider->pagination->pageSize=1;
		$this->assertSame(2,$provider->totalCount);
		$this->assertEquals([1],$provider->getKeys());
		$provider->pagination->setPage(1);
		$provider->refresh();
		$this->assertEquals([2],$provider->getKeys());
	}

	/** Дополнительный фильтр не должен подменять условие архивности задания. */
	public function testJobArchiveWithFilter(): void
	{
		foreach ([[false,[2]],[true,[1,2]]] as [$archive,$expected]) {
			$search=new MaintenanceJobsSearch(['archived'=>$archive]);
			$query=$search->search([$search->formName()=>['name'=>'check']])->query;
			$query->withQuery("SELECT 1 AS id,1 AS archived,NULL AS schedules_id,'check' AS name
				UNION ALL SELECT 2,0,NULL,'check' UNION ALL SELECT 3,0,NULL,'other'",'maintenance_jobs');
			$this->assertEquals($expected,$query->select('maintenance_jobs.id')->orderBy('maintenance_jobs.id')->column());
		}
	}

	/** Счётчики связей обходятся без коллекций, для количества единиц в партиях нужны сами партии. */
	public function testDocumentColumnRelations(): void
	{
		// Виртуальная строка позволяет проверить фактическую загрузку Yii даже в пустой тестовой БД.
		$document=static fn(array $columns)=>(new ContractsSearch())->search([],$columns)->query
			->withQuery('SELECT -1 AS id, NULL AS state_id, NULL AS currency_id','contracts')->one();
		$counts=$document(['attach','techsCount']);
		$this->assertSame('',$counts->sAttach);
		$this->assertEquals(0,$counts->techsCount);
		foreach (['children','techs','services','materials','licItems','currency'] as $name) {
			$this->assertFalse($counts->isRelationPopulated($name),$name);
		}
		foreach (['state_id','deliveryStatus'] as $column) {
			$row=$document([$column]);
			foreach (['state','materials','licItems'] as $name) {
				$this->assertTrue($row->isRelationPopulated($name),$column.'.'.$name);
			}
		}
		foreach (['total','charge','currency'] as $column) {
			$this->assertTrue($document([$column])->isRelationPopulated('currency'),$column);
		}
	}

	/** В отдельной колонке дата больше не входит в составное название документа. */
	public function testDocumentNameLayout(): void
	{
		foreach ([[['name'],true],[['name','date'],false]] as [$columns,$inName]) {
			$search=new ContractsSearch();
			$provider=$search->search([$search->formName()=>['name'=>'2026-03-01']],$columns);
			$this->assertSame($inName,$search->nameOptions['date']);
			// Совпадает только конец интервала в составной дате.
			$provider->query->withQuery("SELECT -1 AS id,'2026-02-01' AS date,'2026-03-01' AS end_date,
				'Doc' AS name,NULL AS pay_id,NULL AS comment",'contracts');
			$this->assertSame($inName?1:0,$provider->getTotalCount());
		}
	}
}
