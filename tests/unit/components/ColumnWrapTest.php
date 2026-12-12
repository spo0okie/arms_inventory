<?php

namespace tests\unit\components;

use app\components\gridColumns\ColumnWrap;
use app\components\gridColumns\DefaultColumn;
use app\components\ListObjectsWidget;
use app\controllers\UiTablesColsController;
use app\models\Comps;
use app\models\links\LicItemsInComps;
use app\models\Services;
use app\models\Techs;
use app\models\ui\UiTablesCols;
use app\models\Users;
use Codeception\Test\Unit;
use kartik\grid\GridView;
use Yii;
use yii\data\ArrayDataProvider;

/** Наследование режима, границы элементов и независимость персональных настроек. */
class ColumnWrapTest extends Unit
{
	/** Тип, множественная связь, локальное исключение и переопределение экрана. */
	public function testDefaults(): void
	{
		$os=new Comps();
		$link=new LicItemsInComps();
		foreach (['os'=>['inline',false], 'raw_version'=>[false,false], 'raw_soft'=>['list',true],
			'ip'=>['list',true], 'segments'=>['wrap',true], 'tags'=>['wrap',true],
			'services_ids'=>['list',true], 'services'=>['list',true]] as $field=>$expected) {
			$this->assertSame($expected,ColumnWrap::defaults($os,$field),$field);
			$this->assertSame($expected,ColumnWrap::defaults($link,'object.'.$field),$field);
		}
		$this->assertSame(['wrap',true],ColumnWrap::defaults(new Services(),'tags'));
		$this->assertSame([false,false],ColumnWrap::defaults(new Techs(),'hostname'));
		$this->assertSame(['inline',true],ColumnWrap::defaults($link,'object.tags','inline'));
		$this->assertSame(['wrap',false],ColumnWrap::defaults($os,'raw_version','wrap'));
		$this->assertSame([false,false],ColumnWrap::defaults($os,'segments',false));
	}

	/** Пользовательский текст экранируется, повторы сохраняются, жёстких разрывов нет. */
	public function testListItems(): void
	{
		$html=ListObjectsWidget::grid(['<b>','A','A']);
		$this->assertSame(3,substr_count($html,'grid-list-item'));
		$this->assertStringContainsString('&lt;b&gt;',$html);
		$this->assertStringNotContainsString('<br',$html);
		$this->assertSame('',ListObjectsWidget::grid([]));
		// В режиме списка скрываем строку целиком, иначе останется пустой промежуток.
		$html=ListObjectsWidget::widget([
			'models'=>[new Comps(['id'=>1,'archived'=>1])],
			'card'=>false, 'title'=>false, 'gridItems'=>true, 'show_archived'=>false,
			'itemRenderer'=>static fn($model)=>'OLD',
		]);
		$this->assertStringContainsString('class="grid-list-item archived-item"',$html);
		$this->assertStringContainsString('display:none',$html);
		$this->assertSame(1,substr_count($html,'archived-item'));
	}

	/** Во вложенной таблице выводятся те же элементы, пустая связь оставляет одну пустую ячейку. */
	public function testNestedCell(): void
	{
		$os=new Comps(['mac'=>"001122334455\nAABBCCDDEEFF"]);
		$link=new LicItemsInComps();
		$link->populateRelation('object',$os);
		$grid=new GridView(['dataProvider'=>new ArrayDataProvider(['allModels'=>[$link]]),'columns'=>[]]);
		$column=new DefaultColumn([
			'grid'=>$grid, 'attribute'=>'object.mac',
			'headerOptions'=>ColumnWrap::headerOptions('test-lic-items','object.mac',$link),
			'contentOptions'=>static fn()=>['class'=>'table-warning'],
		]);
		$html=$column->renderDataCell($link,1,0);
		$this->assertSame(2,substr_count($html,'grid-list-item'));
		$this->assertStringContainsString('table-warning',$html);
		$this->assertStringContainsString('object.mac_col',$html);
		$this->assertStringNotContainsString('expandable-card',$html);
		$this->assertStringNotContainsString('<br',$html);
		$link->populateRelation('object',null);
		$this->assertMatchesRegularExpression('/^<td [^>]+><\/td>$/',$column->renderDataCell($link,1,0));
	}

	/** Контроллер меняет настройку текущего пользователя, заголовок учитывает доступные режимы. */
	public function testPersonalMode(): void
	{
		$transaction=Yii::$app->db->beginTransaction();
		$table='wrap-test-'.bin2hex(random_bytes(6));
		$controller=new UiTablesColsController('ui-tables-cols',Yii::$app);
		$user=Yii::$app->user;
		$identity=$user->getIdentity();
		$request=Yii::$app->request;
		$body=$request->getBodyParams();
		try {
			$user->setIdentity(new Users(['id'=>1]));
			$os=new Comps();
			$request->setBodyParams(['wrapMode'=>'list','user'=>2]);
			$controller->actionSet($table,'segments');
			$header=ColumnWrap::headerOptions($table,'segments',$os);
			$this->assertSame('wrap',$header['data-wrap-default']);
			$this->assertSame('list',$header['data-wrap-mode']);
			$this->assertSame(1,$header['data-wrap-save']);
			$this->assertNull(UiTablesCols::fetchWrapMode($table,'segments',2));
			$this->assertSame(['data-wrap-mode'=>'off'],ColumnWrap::headerOptions($table,'segments',$os,wrapMode:false));

			// После снятия фильтра «ОС / софт» опять содержит одну строку.
			$controller->actionSet($table,'os');
			$this->assertSame('inline',ColumnWrap::headerOptions($table,'os',$os)['data-wrap-mode']);
			$request->setBodyParams(['value'=>'16.25']);
			$controller->actionSet($table,'segments');
			$request->setBodyParams(['wrapMode'=>'']);
			$controller->actionSet($table,'segments');
			$this->assertSame('wrap',ColumnWrap::headerOptions($table,'segments',$os)['data-wrap-mode']);
			$this->assertSame('16.25',UiTablesCols::fetchColWidth($table,'segments'));
		} finally {
			$request->setBodyParams($body);
			$user->setIdentity($identity);
			$transaction->rollBack();
		}
	}

	/** Проверяем оба порядка записи, длинный ключ, изоляцию и сброс в откатываемой транзакции. */
	public function testStoredSettings(): void
	{
		$transaction=Yii::$app->db->beginTransaction();
		$table='wrap-test-'.bin2hex(random_bytes(6));
		$column='object.infrastructureSupportServices';
		try {
			$this->assertTrue(UiTablesCols::saveSetting($table,$column,1,'wrapMode','wrap'));
			$this->assertFalse(UiTablesCols::colWidthsExist($table,1));
			$this->assertNull(UiTablesCols::fetchWrapMode($table,$column,2));
			$this->assertNull(UiTablesCols::fetchWrapMode($table.'-other',$column,1));
			$this->assertSame('wrap',UiTablesCols::fetchWrapMode($table,$column,1));
			$this->assertTrue(UiTablesCols::saveSetting($table,$column,1,'width','13.5'));
			$this->assertTrue(UiTablesCols::colWidthsExist($table,1));
			$this->assertSame('wrap',UiTablesCols::fetchWrapMode($table,$column,1));
			$this->assertTrue(UiTablesCols::saveSetting($table,$column,1,'wrapMode',''));
			$this->assertNull(UiTablesCols::fetchWrapMode($table,$column,1));
			$this->assertSame('13.5',UiTablesCols::fetchColWidth($table,$column,1));
			$this->assertTrue(UiTablesCols::saveSetting($table,$column,1,'wrapMode','list'));
			$this->assertSame('13.5',UiTablesCols::fetchColWidth($table,$column,1));
			$this->assertFalse(UiTablesCols::saveSetting($table,$column,1,'wrapMode','unknown'));
			$this->assertFalse(UiTablesCols::saveSetting($table,$column,1,'width','invalid'));
			$this->assertSame('list',UiTablesCols::fetchWrapMode($table,$column,1));
			$this->assertTrue(UiTablesCols::saveSetting($table,'name',1,'wrapMode','inline'));
			$this->assertTrue(UiTablesCols::saveSetting($table,'name',1,'wrapMode',''));
			$this->assertNull(UiTablesCols::fetchWrapMode($table,'name',1));
		} finally {
			$transaction->rollBack();
		}
	}
}
