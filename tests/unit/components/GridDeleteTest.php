<?php

namespace tests\unit\components;

use app\components\DeleteObjectWidget;
use app\components\DynaGridWidget;
use app\components\LinkObjectWidget;
use app\generation\ModelFactory;
use app\models\ManufacturersDict;
use app\models\Services;
use app\models\SoftVersionTagRule;
use app\models\TechStates;
use Codeception\Test\Unit;
use Yii;
use yii\base\Event;
use yii\data\ArrayDataProvider;
use yii\helpers\Url;

/** Проверяет стоимость и состав действий в строках, включая вложенные таблицы. */
class GridDeleteTest extends Unit
{
	/** Рендерит одну колонку через обычную подготовку DynaGrid без сохранения раскладки в БД. */
	private function grid(string $id, $model, array $columns): string
	{
		return DynaGridWidget::widget([
			'id'=>$id, 'storage'=>DynaGridWidget::TYPE_SESSION, 'docsPanel'=>false,
			'model'=>$model, 'columns'=>$columns,
			'dataProvider'=>new ArrayDataProvider([
				'allModels'=>[$model], 'key'=>'id', 'pagination'=>false, 'sort'=>false,
			]),
		]);
	}

	/** Даже скрытый замок требует проверки обратных связей уже в init() виджета. */
	public function testNestedLinksSkipDeleteWidgetOnlyInGrid(): void
	{
		$state=new TechStates(['id'=>1,'name'=>'Состояние']);
		$link=static fn()=>LinkObjectWidget::widget(['model'=>$state,'links'=>[]]);
		$created=0;
		$count=static function () use (&$created) { $created++; };
		Event::on(DeleteObjectWidget::class,DeleteObjectWidget::EVENT_INIT,$count);
		try {
			$html=$this->grid('outer-actions',$state,['name'=>['value'=>function () use ($state,$link) {
				// После вложенной таблицы внешняя ячейка всё ещё формируется в режиме грида.
				return $this->grid('inner-actions',$state,['name'=>['value'=>$link]])
					.LinkObjectWidget::widget(['model'=>$state,'links'=>['Оборудование'=>1]]);
			}]]);
			$this->assertSame(0,$created);
			$this->assertSame(2,substr_count($html,'update-item-button'));
			$this->assertStringNotContainsString('delete-item-button',$html);
			$this->assertStringContainsString('delete-item-button',$link());
			$this->assertSame(1,$created);
		} finally {
			Event::off(DeleteObjectWidget::class,DeleteObjectWidget::EVENT_INIT,$count);
		}
	}

	/** Вкладка сегмента использует обычный GridView и должна отключать проверку самостоятельно. */
	public function testServiceTableKeepsEditingWithoutCheckingLinks(): void
	{
		$service=new Services(['id'=>1,'name'=>'Сервис','is_service'=>true]);
		$service->populateRelation('sites',[]);
		// Вызов виджета уже означает ошибку, даже когда у услуги нет доступной корзины.
		$fail=fn()=>$this->fail('Вкладка сервисов создала виджет удаления');
		Event::on(DeleteObjectWidget::class,DeleteObjectWidget::EVENT_INIT,$fail);
		try {
			$html=Yii::$app->view->renderFile(Yii::getAlias('@app/views/services/table.php'),[
				'columns'=>['name'], 'searchModel'=>null,
				'dataProvider'=>new ArrayDataProvider(['allModels'=>[$service],'pagination'=>false,'sort'=>false]),
			]);
			$this->assertStringContainsString('update-item-button',$html);
		} finally {
			Event::off(DeleteObjectWidget::class,DeleteObjectWidget::EVENT_INIT,$fail);
		}
	}

	/** При ошибке любой ячейки следующий фрагмент страницы сохраняет свои действия. */
	public function testFailedGridRestoresCardActions(): void
	{
		$state=new TechStates(['id'=>1,'name'=>'Состояние']);
		try {
			$this->grid('failed-actions',$state,['name'=>[
				'value'=>static fn()=>throw new \RuntimeException('Ошибка ячейки'),
			]]);
			$this->fail('Исключение из ячейки должно дойти до вызывающего кода');
		} catch (\RuntimeException $error) {
			$this->assertSame('Ошибка ячейки',$error->getMessage());
		}
		$this->assertStringContainsString('delete-item-button',LinkObjectWidget::widget(['model'=>$state,'links'=>[]]));
	}

	/** Корзина правила расположена в форме и сохраняет контекст общего списка, ПО или тега. */
	public function testRuleDeletionFromEditPage(): void
	{
		$transaction=Yii::$app->db->beginTransaction();
		$previous=Yii::$app->controller;
		try {
			$rule=ModelFactory::create(SoftVersionTagRule::class);
			[$controller]=Yii::$app->createController('soft-version-tag-rule/update');
			Yii::$app->controller=$controller;
			$controller->action=$controller->createAction('update');
			$controller->layout=false;
			foreach ([[],['softId'=>$rule->soft_ids[0]],['tagId'=>$rule->tag_id]] as $index=>$ruleContext) {
				// Один и тот же набор колонок используется в общем списке и обеих карточках.
				$rules=require Yii::getAlias('@app/views/soft-version-tag-rule/columns.php');
				$params=['id'=>$rule->id]+$ruleContext;
				$html=$this->grid('rule-actions-'.$index,$rule,['actions'=>$rules['actions']]);
				$this->assertStringContainsString(Url::to(['/soft-version-tag-rule/update']+$params),html_entity_decode($html));
				$this->assertStringNotContainsString('/delete',$html);
				$dom=new \DOMDocument();
				$dom->loadHTML($controller->actionUpdate(...$params),LIBXML_NOERROR|LIBXML_NOWARNING);
				$links=(new \DOMXPath($dom))->query('//a[@data-method="post" and @data-confirm and not(ancestor::form)]');
				$this->assertCount(1,$links);
				$this->assertSame(Url::to(['/soft-version-tag-rule/delete']+$params),$links->item(0)->getAttribute('href'));
			}
		} finally {
			Yii::$app->controller=$previous;
			$transaction->rollBack();
		}
	}

	/** Стандартный ActionColumn Yii позволяет открыть и изменить запись словаря. */
	public function testDictionaryActions(): void
	{
		$dict=require Yii::getAlias('@app/views/manufacturers-dict/columns.php');
		// В тесте без HTTP-запроса задаём контроллер для относительных маршрутов Yii.
		$dict['actions']['controller']='/manufacturers-dict';
		$html=$this->grid('dict-actions',new ManufacturersDict(['id'=>4]),['actions'=>$dict['actions']]);
		$this->assertStringContainsString('/view',$html);
		$this->assertStringContainsString('/update',$html);
		$this->assertStringNotContainsString('/delete',$html);
	}
}
