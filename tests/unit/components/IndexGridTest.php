<?php

namespace tests\unit\components;

use app\components\DynaGridWidget;
use app\helpers\ModelHelper;
use app\helpers\StringHelper;
use app\models\Currency;
use app\models\Materials;
use app\models\MaterialsUsages;
use app\models\SoftVersionTagRule;
use Codeception\Test\Unit;
use Yii;
use yii\data\ArrayDataProvider;
use yii\helpers\Html;
use yii\helpers\Url;

/** Проверяет действия, раскладки и постраничные итоги общего списка. */
class IndexGridTest extends Unit
{
	/** Без Search и первой строки общий шаблон всё равно получает подписи из модели. */
	public function testEmptyListWithoutSearch(): void
	{
		$controller=Yii::$app->controller;
		$previous=Url::previous();
		try {
			$model=new SoftVersionTagRule();
			[$rules]=Yii::$app->createController('soft-version-tag-rule/index');
			Yii::$app->controller=$rules;
			$rules->action=$rules->createAction('index');
			// Пустой провайдер не зависит от наполнения тестовой базы.
			$html=$rules->renderPartial('/layouts/index',[
				'model'=>$model,'dataProvider'=>new ArrayDataProvider(['allModels'=>[]]),
			]);
			$this->assertStringContainsString($model->getAttributeLabel('soft_ids'),strip_tags($html));
			$this->assertStringContainsString($model::$addButtonText,strip_tags($html));
		} finally {
			Yii::$app->controller=$controller;
			Url::remember($previous);
		}
	}

	/** Поиск с главной и возврат из карточки сохраняют ФИО в видимых полях и остальные параметры. */
	public function testUsersNameFilters(): void
	{
		$request=Yii::$app->request;
		$controller=Yii::$app->controller;
		$params=$request->queryParams;
		$url=$request->url;
		$previous=Url::previous();
		$cache=DynaGridWidget::$visibleColumnsCache;
		$instance=DynaGridWidget::$instance;
		try {
			[$users]=Yii::$app->createController('users/index');
			Yii::$app->controller=$users;
			$users->layout=false;
			// Отдельно проверяем явно заполненное второе поле и обе скрытые колонки.
			foreach ([
				[['Ename'],[],['Ename'=>'name']],
				[['shortName'],[],['shortName'=>'name']],
				[['shortName','Ename'],[],['shortName'=>'name','Ename'=>'name']],
				[['shortName','Ename'],['Ename'=>'full'],['shortName'=>'name','Ename'=>'full']],
				[[],[],[]],
			] as [$columns,$input,$expected]) {
				DynaGridWidget::$visibleColumnsCache['users-index']=array_map(
					static fn($field)=>hash('crc32',$field),array_merge(['Login'],$columns)
				);
				$other=['Login'=>'test-login'];
				$request->setQueryParams(['UsersSearch'=>$input+['shortName'=>'name']+$other,'sort'=>'Login']);
				$users->runAction('index');
				$this->assertEquals($expected+$other,$request->get('UsersSearch'));
				parse_str(parse_url(Url::previous(),PHP_URL_QUERY)??'',$back);
				$this->assertEquals($expected+$other,$back['UsersSearch']??null);
				$this->assertSame('Login',$back['sort']??null);
			}
		} finally {
			Yii::$app->controller=$controller;
			$request->setQueryParams($params);
			$request->setUrl($url);
			Url::remember($previous);
			DynaGridWidget::$visibleColumnsCache=$cache;
			DynaGridWidget::$instance=$instance;
		}
	}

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
