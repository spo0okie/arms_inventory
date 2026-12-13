<?php

namespace tests\unit\components;

use app\components\TableTreePrefixWidget;
use app\helpers\ArrayHelper;
use app\models\MaintenanceJobs;
use app\models\Services;
use app\models\TechModels;
use app\models\Techs;
use app\models\TechTypes;
use Codeception\Test\Unit;
use Yii;
use yii\data\ArrayDataProvider;

/** Проверки деревьев и печатных ведомостей на моделях в памяти. */
class SpecialTablesTest extends Unit
{
	/** Дерево читает всю ветвь даже после вывода одной страницы исходного списка. */
	public function testTreeKeepsBranchAndOrder(): void
	{
		foreach ([Services::class,MaintenanceJobs::class] as $class) {
			$rows=[];
			// Внук приходит раньше родителя, у последнего узла родитель отсеян фильтром.
			foreach ([[4,3],[1,10],[3,1],[2,1],[5,99]] as [$id,$parent]) {
				$rows[]=new $class(['id'=>$id,'parent_id'=>$parent]);
			}
			$source=new ArrayDataProvider([
				'allModels'=>$rows,'key'=>'id','sort'=>false,
				'pagination'=>['pageSize'=>1,'page'=>1],
			]);
			$this->assertSame([1],$source->getKeys());
			$tree=ArrayHelper::treeProvider($source,10);
			$this->assertFalse($tree->getPagination());
			$this->assertSame([1,3,4,2],array_column($tree->getModels(),'id'));
			$this->assertSame([0,1,2,1],array_column($tree->getModels(),'treeDepth'));
			$this->assertSame(['└',' ├',' │└',' └'],array_column($tree->getModels(),'treePrefix'));
			$this->assertSame([1],$source->getKeys());
			$this->assertSame([],ArrayHelper::treeProvider($source)->getModels());
		}
	}

	/** Плоское имя не получает отступ, дочерняя строка и родитель получают разные линии. */
	public function testNameColumn(): void
	{
		$name=static fn($row)=>'<b>'.$row->id.'</b>';
		$column=TableTreePrefixWidget::nameColumn($name,connectChildren:true);
		$parent=new Services(['id'=>1]);
		$child=new Services(['id'=>2,'parent_id'=>1]);
		$this->assertSame('<b>1</b>',$column['value']($parent));
		$source=new ArrayDataProvider(['allModels'=>[$parent,$child],'pagination'=>false]);
		ArrayHelper::treeProvider($source);
		$this->assertStringContainsString('table-tree-v-line',$column['value']($parent));
		$this->assertSame('<b>1</b>',TableTreePrefixWidget::nameColumn($name)['value']($parent));
		$this->assertStringContainsString('tree-col',$column['contentOptions']($child)['class']);
		$this->assertStringContainsString('table-tree-h-line',$column['value']($child));
		$this->assertSame('2',strip_tags($column['value']($child)));
	}

	/** Оба акта открываются без сотрудников. Одиночный акт не включает состав АРМ. */
	public function testEquipmentActs(): void
	{
		$device=new TechModels(['name'=>'M']);
		$device->populateRelation('manufacturer',null);
		$device->populateRelation('type',new TechTypes(['name'=>'T']));
		$items=[];
		foreach (['A','B','C'] as $number) {
			$item=new Techs(['num'=>'INV-'.$number,'sn'=>'SN<'.$number.'>']);
			$item->populateRelation('model',$device);
			$items[]=$item;
		}
		$model=$items[0];
		$model->populateRelation('armTechs',[$items[1]]);
		$model->populateRelation('installedTechs',[$items[2]]);
		$model->populateRelation('user',null);
		$model->populateRelation('itStaff',null);
		$session=Yii::$app->session;
		$previous=$session->getFlash('error',null,true);
		try {
			foreach (['act-single'=>['A'],'act'=>['A','B','C']] as $doc=>$expected) {
				$html=Yii::$app->view->renderFile(Yii::getAlias('@app/views/techs/docs/'.$doc.'.php'),['model'=>$model]);
				$this->assertNotEmpty($session->getFlash('error',null,true));
				preg_match_all('~INV-([ABC])~',$html,$numbers);
				$this->assertSame($expected,$numbers[1]);
				$this->assertSame(3,substr_count($html,'rowspan="'.count($expected).'"'));
				$this->assertStringContainsString('SN&lt;A&gt;',$html);
				$this->assertDoesNotMatchRegularExpression('~<tr>\s*</tr>~',$html);
			}
		} finally {
			$session->removeFlash('error');
			if ($previous!==null) $session->setFlash('error',$previous);
		}
	}
}
