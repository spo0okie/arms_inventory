<?php

namespace tests\unit\components;

use app\components\DynaGridWidget;
use app\components\TabsWidget;
use app\models\Comps;
use app\models\Currency;
use app\models\Techs;
use app\models\Users;
use app\models\UsersSearch;
use Codeception\Test\Unit;
use Yii;
use yii\base\Event;
use yii\data\ActiveDataProvider;
use yii\data\ArrayDataProvider;
use yii\db\Expression;

/** Проверяет независимые таблицы карточки без записей в рабочие таблицы. */
class GridTabsTest extends Unit
{
	/** Порядок создания провайдеров не должен определять, к какой таблице относится URL. */
	public function testIndependentPages(): void
	{
		$request=Yii::$app->request;
		$params=$request->queryParams;
		$controller=Yii::$app->controller;
		// Проверяем именно загруженные модели, ведь в HTML можно обрезать и полный массив.
		$loaded=[];
		$record=static function(Event $event) use (&$loaded) {
			$loaded[]=(int)$event->sender->id;
		};
		Event::on(Currency::class,Currency::EVENT_AFTER_FIND,$record);
		try {
			[$page]=Yii::$app->createController('partners/view');
			Yii::$app->controller=$page;
			$page->action=$page->createAction('view');
			$request->setQueryParams([
				'first-page'=>2,'first-per-page'=>2,'first-sort'=>'-id',
				'second-page'=>2,'second-per-page'=>1,'sort'=>'-id','page'=>3,'tab'=>'b',
			]);
			// Один и тот же набор из трёх строк, разные размеры страниц и порядок.
			$rows=new Expression('(SELECT 1 AS id UNION ALL SELECT 2 UNION ALL SELECT 3)');
			$query=Currency::find()->from([Currency::tableName()=>$rows]);
			$first=new ActiveDataProvider(['id'=>'first','query'=>clone $query,'sort'=>['attributes'=>['id']]]);
			$grid=['columns'=>['id'],'storage'=>DynaGridWidget::TYPE_SESSION];
			$secondTab=TabsWidget::dynagridTab('b','B',$query,['id'=>'second']+$grid);
			$firstTab=TabsWidget::dynagridTab('a','A',$first,$grid);
			foreach ([[$firstTab,'1'],[$secondTab,'2']] as [$tab,$expected]) {
				$this->assertStringContainsString('3',strip_tags($tab['label']));
				preg_match_all('~<tr\b[^>]*data-key="([^"]+)"~',$tab['content'],$keys);
				$this->assertSame([$expected],$keys[1]);
			}
			$this->assertStringContainsString('second-page=2',$firstTab['content']);
			$this->assertStringContainsString('first-sort=-id',$secondTab['content']);
			// После перехода по ссылке на B пользователь может переключиться на A и листать её.
			$this->assertStringContainsString('tab=a',$first->pagination->createUrl(0));
			$this->assertStringContainsString('tab=a',$first->sort->createUrl('id'));
			$empty=TabsWidget::dynagridTab('c','C',$query->where('0=1'),['id'=>'empty']+$grid);
			$this->assertSame('C0',strip_tags($empty['label']));
			$this->assertSame('muted-tab',$empty['headerOptions']['class']);
			$this->assertStringNotContainsString('data-key=',$empty['content']);
			$this->assertSame([2,1],$loaded);
		} finally {
			Event::off(Currency::class,Currency::EVENT_AFTER_FIND,$record);
			$request->setQueryParams($params);
			Yii::$app->controller=$controller;
		}
	}

	/** Сортировка по скрытой связи нужна ещё при подготовке SQL, до вывода вкладки. */
	public function testEmployeeSortBeforeRender(): void
	{
		$request=Yii::$app->request;
		$params=$request->queryParams;
		try {
			$request->setQueryParams(['staff-sort'=>'-orgStruct_name','sort'=>'Login']);
			$provider=(new UsersSearch())->search([],['Login'],'staff');
			$this->assertSame(['org_struct.name'=>SORT_DESC],$provider->sort->orders);
			$this->assertSame('staff-page',$provider->pagination->pageParam);
			// Запрос должен выполниться и в пустой БД без предварительного выбора столбца отдела.
			$this->assertIsArray($provider->query->limit(1)->orderBy($provider->sort->orders)->all());
		} finally {
			$request->setQueryParams($params);
		}
	}

	/** Каталог сервисов подключается до запроса строк. Итог зависит только от переданной страницы. */
	public function testServiceTotals(): void
	{
		$columns=require Yii::getAlias('@app/views/services/columns.php');
		$support=$columns['responsible']['footer'];
		$objects=$columns['compsAndTechs']['footer'];
		$users=[];
		foreach (range(1,11) as $id) $users[]=new Users(['id'=>$id,'Ename'=>'User'.$id]);
		// Сотрудник повторяется в поддержке, ОС и оборудование имеют одинаковые первичные ключи.
		$row=(object)[
			'responsibleRecursive'=>$users[0],'supportRecursive'=>[$users[0],$users[1]],
			'comps'=>[new Comps(['id'=>1,'name'=>'WORKSTATION'])],
			'techs'=>[new Techs(['id'=>1,'num'=>'DEVICE'])],
		];
		$this->assertSame('',$support([]));
		$this->assertSame('',$objects([]));
		$this->assertSame('На страницеUser1, User2',strip_tags($support([$row,$row])));
		$this->assertSame('На страницеWORKSTATION, DEVICE',strip_tags($objects([$row,$row])));
		$row->supportRecursive=$users;
		$this->assertStringContainsString('<summary>Показать 11 человек</summary>',$support([$row]));

		// В карточке сегмента обычный GridView должен получить те же готовые итоги.
		$html=Yii::$app->view->renderFile(Yii::getAlias('@app/views/services/table.php'),[
			'columns'=>['responsible','compsAndTechs'],'searchModel'=>null,
			'dataProvider'=>new ArrayDataProvider(['allModels'=>[$row,$row],'pagination'=>false,'sort'=>false]),
		]);
		$this->assertSame(1,preg_match('~<tfoot\b[^>]*>(.*?)</tfoot>~s',$html,$matches));
		$this->assertStringContainsString('<summary>Показать 11 человек</summary>',$matches[1]);
		$this->assertStringContainsString('На страницеWORKSTATION, DEVICE',strip_tags($matches[1]));
	}
}
