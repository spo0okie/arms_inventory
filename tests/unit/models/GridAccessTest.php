<?php

namespace tests\unit\models;

use app\generation\ModelFactory;
use app\models\Aces;
use app\models\Acls;
use app\models\Services;
use app\modules\schedules\models\Schedules;
use app\modules\schedules\models\SchedulesAclSearch;
use app\tests\_support\GridQueryCountTrait;
use Codeception\Test\Unit;
use Yii;

/** Проверки вычисляемых колонок доступа на связях демо-стенда и пересекающихся ветвях. */
class GridAccessTest extends Unit
{
	use GridQueryCountTrait;

	private $controller;

	/** Для абсолютных путей шаблонов нужен контроллер веб-приложения. */
	protected function _before(): void
	{
		$this->controller=Yii::$app->controller;
		Yii::$app->controller=new \yii\web\Controller('aces',Yii::$app);
	}

	/** Возвращаем контекст для остальных тестов набора. */
	protected function _after(): void
	{
		Yii::$app->controller=$this->controller;
	}

	/** Сравниваем HTML каждой ячейки с одиночным выводом, включая действие с несколькими маршрутами. */
	public function testRoutesAreReadyBeforeRendering(): void
	{
		Aces::resetTransitCache();
		foreach (['aces'=>Aces::class,'acls'=>Acls::class] as $view=>$class) {
			$rows=$class::find()->orderBy('id')->all();
			$this->assertNotEmpty($rows);
			$columns=$this->prepareGridColumns("views/$view",$rows,[]);
			$render=$columns['transit']['value'];
			$expected=array_map($render,$rows);
			$this->assertStringContainsString('fw-bold',implode('',$expected));
			$rows=$class::find()->orderBy('id')->all();
			$this->prepareGridColumns("views/$view",$rows,['transit']);
			$sql=$this->queryCount(function () use ($expected,$render,$rows) {
				$this->assertSame($expected,array_map($render,$rows));
			});
			$this->assertSame(0,$sql,"$view — чтение маршрутов из ячеек");
		}
	}

	/** Архивность ACE зависит от всех субъектов, даже если на экране осталось одно имя. */
	public function testNameWithoutTransit(): void
	{
		$rows=Aces::find()->all();
		$expected=array_column($rows,'archived','id');
		$rows=Aces::find()->all();
		$this->prepareGridColumns('views/aces',$rows,['name']);
		$this->assertFalse($rows[0]->isRelationPopulated('accessTypes'));
		$this->assertFalse($rows[0]->isRelationPopulated('accessRoutes'));
		$this->assertSame(0,$this->queryCount(function () use ($rows,$expected) {
			$this->assertSame($expected,array_column($rows,'archived','id'));
		}));
	}

	/** Каждый узел виден с адресами и маркерами, в том числе через сервис внутри сегмента. */
	public function testNodesAndResourceAddresses(): void
	{
		foreach (['aces'=>[Aces::class,'subject_nodes'],'acls'=>[Acls::class,'subjects_nodes']] as $view=>[$class,$key]) {
			$rows=$class::find()->all();
			$expected=$this->nodes($rows);
			$this->assertNotEmpty(array_filter($expected));
			$rows=$class::find()->all();
			$this->prepareGridColumns("views/$view",$rows,[$key,'resource_nodes']);
			$this->assertSame(0,$this->queryCount(function () use ($rows,$expected) {
				$this->assertSame($expected,$this->nodes($rows));
			}),$view);
		}
	}

	/** Сохраняем порядок, тип и адреса показанных узлов обеих сторон. */
	private function nodes(array $rows): array
	{
		$result=[];
		foreach ($rows as $row) {
			$acl=$row instanceof Acls ? $row : $row->acl;
			$owners=$row instanceof Acls ? $row->aces : [$row];
			$owners[]=$acl;
			foreach ($owners as $owner) {
				foreach ($owner->nodes as $node) {
					if (!is_object($node)) continue;
					$ips=[];
					if ($node->hasMethod('getNetIps')) {
						foreach ($node->netIps as $ip) $ips[$ip->id]=$ip->network?->segment?->marker?->id;
					}
					$result[$row->id][]=[$owner->uuid(),$node->uuid(),$ips];
				}
			}
		}
		return $result;
	}

	/** Разные экземпляры одного сервиса могут прийти напрямую и через сегмент. */
	public function testServiceBranchesKeepBothInstances(): void
	{
		$tx=Yii::$app->db->beginTransaction();
		try {
			$root=ModelFactory::create(Services::class,['empty'=>true]);
			$child=ModelFactory::create(Services::class,['empty'=>true,'overrides'=>['parent_id'=>$root->id]]);
			$copy=Services::findOne($root->id);
			$leaf=Services::findOne($child->id);
			$rows=[Services::findOne($root->id),$copy,$leaf];
			$this->assertSame(1,$this->queryCount(fn()=>Services::loadGridBranches($rows)));
			foreach ($rows as $item) $this->assertTrue($item->isRelationPopulated('children'));
			foreach ([$rows[0],$copy] as $row) $this->assertContains($leaf,$row->children);
			$this->assertSame([],$leaf->children);
		} finally {
			$tx->rollBack();
		}
	}

	/** Без колонки узлов адреса пользователей и ОС всё равно видны в субъектах сетевого доступа. */
	public function testSubjectAddresses(): void
	{
		$rows=Aces::find()->all();
		$this->prepareGridColumns('views/aces',$rows,['subjects']);
		// Отдельный справочник типов доступа загружается один раз, здесь проверяем адреса.
		$rows=array_filter($rows,static fn($ace)=>$ace->hasIpAccess());
		$this->assertNotEmpty($rows);
		$this->assertSame(0,$this->queryCount(function () use ($rows) {
			foreach ($rows as $ace) {
				foreach (array_merge($ace->users,$ace->comps) as $host) $this->assertIsArray($host->netIps);
			}
		}));
	}

	/** Окраска ячеек периода соответствует API расписания и не перечитывает только что выбранные строки. */
	public function testPeriodStatus(): void
	{
		$rows=(new SchedulesAclSearch())->search([],['accessPeriods'])->getModels();
		$this->assertNotEmpty($rows);
		$expected=[];
		foreach ($rows as $row) {
			$expected[]=$row->isWorkTime(date('Y-m-d'),date('H:i:s'))?'bg-green-striped':'bg-red-striped';
		}
		$columns=$this->prepareGridColumns('modules/schedules/views/scheduled-access',$rows,['accessPeriods']);
		$this->assertSame(0,$this->queryCount(function () use ($columns,$rows,$expected) {
			foreach ($rows as $i=>$row) {
				$options=$columns['accessPeriods']['contentOptions']($row);
				$this->assertStringContainsString($expected[$i],$options['class']);
			}
		}));
	}

	/** Расписания используют те же субъекты и сегменты. Скрытые колонки не требуют этих коллекций. */
	public function testScheduledAccess(): void
	{
		$search=new SchedulesAclSearch();
		$rows=$search->search([],['name'])->getModels();
		$this->assertNotEmpty($rows);
		$path='modules/schedules/views/scheduled-access';
		$this->prepareGridColumns($path,$rows,['name']);
		foreach ($rows as $row) {
			$this->assertTrue($row->isAcl);
			foreach ($row->acls as $acl) $this->assertFalse($acl->isRelationPopulated('aces'));
		}
		$expected=$this->scheduleFields($rows);
		$rows=Schedules::findAll(array_column($rows,'id'));
		$this->prepareGridColumns($path,$rows,['objects','resources','aclSegments','accessTypes','acePartners','aceDepartments']);
		$this->assertSame(0,$this->queryCount(function () use ($expected,$rows) {
			$this->assertEquals($expected,$this->scheduleFields($rows));
		}));
	}

	/** Сравнение по идентификаторам сохраняет различие классов и текстовых субъектов. */
	private function scheduleFields(array $rows): array
	{
		$values=[];
		foreach ($rows as $row) {
			$keys=static fn($items)=>array_map(static fn($v)=>is_object($v)?$v->uuid():$v,$items);
			$values[$row->id]=[
				$keys($row->aclSegments),$keys($row->acePartners),$keys($row->aceDepartments),
				$keys(array_column($row->acls,'resource')),
			];
			foreach ($row->aces as $ace) $values[$row->id][]=[$keys($ace->subjects),$keys($ace->accessTypes)];
		}
		return $values;
	}
}
