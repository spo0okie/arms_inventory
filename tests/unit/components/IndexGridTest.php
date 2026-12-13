<?php

namespace tests\unit\components;

use app\components\DynaGridWidget;
use app\helpers\ModelHelper;
use app\helpers\StringHelper;
use app\models\Currency;
use app\models\Materials;
use app\models\MaterialsUsages;
use Codeception\Test\Unit;
use Yii;
use yii\data\ArrayDataProvider;
use yii\helpers\Html;
use yii\helpers\Url;

/** Проверяет действия, раскладки и постраничные итоги общего списка. */
class IndexGridTest extends Unit
{
	/** Список с обязательной родительской записью ведёт к её выбору и не предлагает прямое создание. */
	public function testCreateFromParent(): void
	{
		$original=Yii::$app->controller;
		try {
			foreach (ModelHelper::getModelClasses() as $class) {
				if (!isset($class::$indexCreateFrom)) continue;
				$id=StringHelper::class2Id($class);
				[$controller]=Yii::$app->createController($id.'/index');
				Yii::$app->controller=$controller;
				$controller->layout=false;
				$html=$controller->runAction('index');
				$parent=StringHelper::class2Id($class::$indexCreateFrom['model']);
				$this->assertStringContainsString('href="'.Url::to(["/$parent/index"]).'"',$html,$class);
				$this->assertStringContainsString(Html::encode($class::$indexCreateFrom['hint']),$html,$class);
				$this->assertStringNotContainsString('href="'.Url::to(["/$id/create"]).'"',$html,$class);
			}
		} finally {
			Yii::$app->controller=$original;
		}
	}

	/** Стоимость и НДС считаются по строкам выбранной страницы отдельно для каждой валюты. */
	public function testMaterialUsagePageTotals(): void
	{
		$rows=[];
		// Вторая страница содержит две строки одной валюты и одну другой.
		foreach ([[1,900],[1,900],[1,900],[1,30],[2,50],[1,10]] as $i=>[$currencyId,$cost]) {
			$material=new Materials(['count'=>2,'cost'=>$cost,'charge'=>$cost/5,'currency_id'=>$currencyId]);
			$material->populateRelation('currency',new Currency(['id'=>$currencyId,'symbol'=>'C'.$currencyId]));
			$row=new MaterialsUsages(['id'=>$i+1,'count'=>1]);
			$row->populateRelation('material',$material);
			$rows[]=$row;
		}
		$dataProvider=new ArrayDataProvider([
			'allModels'=>$rows,'key'=>'id',
			'pagination'=>['pageSize'=>3,'page'=>0,'route'=>'materials-usages/index'],
		]);
		$columns=require Yii::getAlias('@app/views/materials-usages/columns.php');
		// DynaGrid применяет настройки страницы уже после подключения каталога колонок.
		$dataProvider->pagination->setPage(1);
		$this->assertSame([4,5,6],$dataProvider->getKeys(),'Подключение колонок не должно фиксировать страницу.');
		$html=DynaGridWidget::widget([
			'id'=>'test-usage-totals','model'=>new MaterialsUsages(),'dataProvider'=>$dataProvider,
			'allowPageSetting'=>false,'docsPanel'=>false,
			'columns'=>array_intersect_key($columns,['cost'=>true,'charge'=>true]),
		]);
		$this->assertSame(1,preg_match('~<tfoot\b[^>]*>(.*?)</tfoot>~s',$html,$matches));
		$this->assertStringContainsString('На странице',$matches[1]);
		preg_match_all('~\d+\.\d{2}C\d+~',$matches[1],$amounts);
		$this->assertSame(['20.00C1','25.00C2','4.00C1','5.00C2'],$amounts[0]);
	}

	/** Явное отключение итогов исключает вызов обработчика даже при наличии строк. */
	public function testDisabledPageFooter(): void
	{
		$html=DynaGridWidget::widget([
			'id'=>'test-no-totals','model'=>new MaterialsUsages(),'docsPanel'=>false,
			'gridOptions'=>['showFooter'=>false],
			'dataProvider'=>new ArrayDataProvider([
				'allModels'=>[new MaterialsUsages(['id'=>1,'count'=>2])],'pagination'=>false,
			]),
			'columns'=>['count'=>[
				'value'=>'count',
				'footer'=>static fn()=>throw new \LogicException('Итоги отключены'),
			]],
		]);
		$this->assertStringNotContainsString('<tfoot',$html);
	}

	/** Поиск и шаблон должны использовать один ID, а вкладки — свои настройки. */
	public function testVisibleAttributesUseIndexLayout(): void
	{
		$cache=DynaGridWidget::$visibleColumnsCache;
		$instance=DynaGridWidget::$instance;
		try {
			foreach (ModelHelper::getModelClasses() as $class) {
				$index=StringHelper::class2Id($class).'-index';
				$this->assertSame($class::$indexGridId??$index,DynaGridWidget::resolveGridId($class),$class);
				if (!isset($class::$indexGridId)) continue;

				$model=new $class();
				$field=array_key_first($model->attributeData());
				// Только под прежним ID есть видимая колонка. Kartik хранит CRC32 её атрибута.
				$tab=$index.'-tab';
				DynaGridWidget::$visibleColumnsCache=[
					$index=>[],
					$class::$indexGridId=>[hash('crc32',$field)],
					$tab=>[],
				];
				$this->assertSame([$field],DynaGridWidget::fetchVisibleAttributes($model,$index),$class);
				$this->assertSame([],DynaGridWidget::fetchVisibleAttributes($model,$tab),$class);
			}
		} finally {
			DynaGridWidget::$visibleColumnsCache=$cache;
			DynaGridWidget::$instance=$instance;
		}
	}
}
