<?php

namespace tests\unit\models;

use app\controllers\ArmsBaseController;
use app\helpers\ModelHelper;
use app\helpers\StringHelper;
use app\tests\_support\GridQueryCountTrait;
use Codeception\Test\Unit;
use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\ActiveRecord;
use yii\db\Exception;
use yii\db\Schema;
use yii\helpers\FileHelper;
use yii\validators\EachValidator;
use yii\validators\RangeValidator;

/** Проверяет загрузку параметров поиска и разрешение имён в реальных запросах списков. */
class SearchQueryTest extends Unit
{
	use GridQueryCountTrait;

	/** ModelHelper по умолчанию исключает Search, поэтому передаём ему именно эти файлы. */
	public function searchModels(): iterable
	{
		$root=dirname(__DIR__,3);
		foreach (['models','modules'] as $dir) {
			$files=FileHelper::findFiles($root.'/'.$dir,['only'=>['*Search.php']]);
			foreach (ModelHelper::getModelClasses($files) as $class) {
				yield $class=>[$class];
			}
		}
	}

	/** Даже у модели без объявленных сценариев проверяем запрос списка по умолчанию. */
	private function scenarioNames(string $class): array
	{
		return array_keys((new $class())->scenarios()) ?: [Model::SCENARIO_DEFAULT];
	}

	/** Непустой ввод активирует условие. Для проверки имён столбцов совпадения не нужны. */
	private function sample(Model $model,string $field): mixed
	{
		foreach ($model->getActiveValidators($field) as $validator) {
			if ($validator instanceof EachValidator) return [1];
			if ($validator instanceof RangeValidator) return $validator->range[0];
		}
		// MySQL проверяет дату даже в запросе с LIMIT 0. Тип берём из реальной колонки.
		if ($model instanceof ActiveRecord) {
			$type=$model::getTableSchema()->getColumn($field)?->type;
			if (in_array($type,[Schema::TYPE_DATE,Schema::TYPE_DATETIME,Schema::TYPE_TIMESTAMP],true)) {
				return '2025-01-15';
			}
		}
		// Существующий id может загрузить связи записи в другие поля поисковой модели.
		return $field==='id' ? PHP_INT_MAX : '1';
	}

	/** Передаём один параметр в том же формате, что и фильтр в URL списка. */
	private function filterParams(Model $model,string $field): array
	{
		$input=[$field=>$this->sample($model,$field)];
		$form=$model->formName();
		return $form==='' ? $input : [$form=>$input];
	}

	/**
	 * Каждое разрешённое в сценарии поле должно принимать ввод через Model::load().
	 * @dataProvider searchModels
	 */
	public function testSearchAttributesLoad(string $class): void
	{
		$errors=[];
		foreach ($this->scenarioNames($class) as $scenario) {
			$model=new $class(['scenario'=>$scenario]);
			foreach ($model->safeAttributes() as $field) {
				// Изолируем сеттеры, которые при загрузке заполняют и другие поля модели.
				$target=new $class(['scenario'=>$scenario]);
				try {
					if (!$target->load($this->filterParams($target,$field))) {
						$errors[]="$scenario / $field — модель не приняла параметры формы";
					}
				} catch (\Throwable $e) {
					$errors[]="$scenario / $field — ".$e->getMessage();
				}
			}
		}
		$this->assertEmpty($errors,implode("\n",$errors));
	}

	/** Пустое поле поиска по ID не должно вызывать загрузчик связей новой модели. */
	public function testEmptyLinkFilters(): void
	{
		foreach ($this->searchModels() as [$class]) {
			foreach ($this->scenarioNames($class) as $scenario) {
				$model=new $class(['scenario'=>$scenario]);
				foreach ($model->safeAttributes() as $field) {
					if (!str_ends_with($field,'_ids') || !$model->canSetProperty($field)) continue;
					// Проверяем чтение на свежем экземпляре, чтобы не учитывать первый запрос схемы.
					$model->$field;
					$empty=new $class(['scenario'=>$scenario]);
					$this->assertSame(0,$this->queryCount(static fn()=>$empty->$field),"$class / $scenario / $field");
				}
			}
		}
	}

	/** Штатный actionIndex переключает archived даже при отсутствии архивных строк в БД. */
	public function testArchiveSwitchChangesQuery(): void
	{
		$ignored=[];
		foreach ($this->searchModels() as [$class]) {
			$model=new $class();
			if (!$model->hasAttribute('archived') && !$model->canSetProperty('archived')) continue;

			// actionIndex ищет {modelClass}Search. Родитель Search может быть другой моделью.
			$controller=StringHelper::class2Controller(substr($class,0,-strlen('Search')));
			if (!method_exists($controller,'actionIndex')) continue;
			$index=new \ReflectionMethod($controller,'actionIndex');
			if ($index->getDeclaringClass()->getName()!==ArmsBaseController::class) continue;

			// Сравниваем SQL с подставленными параметрами. Число строк может совпадать.
			$model->archived=false;
			$active=$model->search([])->query->createCommand()->rawSql;
			$model=new $class();
			$model->archived=true;
			$all=$model->search([])->query->createCommand()->rawSql;
			if ($active===$all) $ignored[]=$class;
		}
		$this->assertEmpty($ignored,'Переключение архива не меняет SQL у '.implode(', ',$ignored));
	}

	/** Берём все поиски, получающие от грида раскладку отдельным параметром. */
	public function layoutModels(): iterable
	{
		foreach ($this->searchModels() as $key=>$args) {
			if ((new \ReflectionMethod($args[0],'search'))->getNumberOfParameters()>1) yield $key=>$args;
		}
	}

	/**
	 * Видимые поля могут менять with() и подготовку страницы, но не SQL отбора строк.
	 * Проверяем и пустой ввод, и каждый активный фильтр с обеими раскладками.
	 * @dataProvider layoutModels
	 */
	public function testSelectionIndependentOfLayout(string $class): void
	{
		foreach ($this->scenarioNames($class) as $scenario) {
			$model=new $class(['scenario'=>$scenario]);
			$cases=['без фильтра'=>[]];
			foreach ($model->safeAttributes() as $field) {
				if ($model->canSetProperty($field)) $cases[$field]=$this->filterParams($model,$field);
			}
			foreach ($cases as $field=>$params) {
				$sql=[];
				foreach ([null,[]] as $columns) {
					$search=new $class(['scenario'=>$scenario]);
					$provider=$search->search($params,$columns);
					$sql[]=$provider->query->createCommand()->rawSql;
				}
				$this->assertTrue($sql[0]===$sql[1],"$class / $scenario / $field — раскладка меняет SQL отбора");
			}
		}
	}

	/** Строит запрос заново для каждой сортировки, поскольку она может добавлять свои JOIN. */
	private function checkQuery(Model $model,array $params,?array $columns,?string $order=null): ActiveDataProvider
	{
		Yii::$app->request->setQueryParams($params);
		$provider=$model->search($params,$columns);
		if ($model->hasErrors()) throw new \RuntimeException(implode(', ',$model->getFirstErrors()));
		if ($provider->getPagination()!==false) $provider->getTotalCount();

		// При totalCount=0 Yii пропускает SELECT страницы. СУБД должна проверить и его ORDER BY.
		$query=clone $provider->query;
		if ($sort=$provider->getSort()) {
			// У провайдеров с автоматической сортировкой Yii меняет имя dp-N-sort на каждом вызове.
			if ($order!==null) $sort->params=[$sort->sortParam=>$order];
			$query->addOrderBy($sort->getOrders(true));
		}
		// В prepare() Yii разворачивает joinWith() и может перенести orderBy() связи в запрос страницы.
		// Сравниваем только внешний порядок, включая явно заданные поиском ключи и их направления.
		$expectedOrder=$query->orderBy;
		$query->limit(0)->createCommand()->queryAll();
		$this->assertSame($expectedOrder,$query->orderBy,'Связь изменила ORDER BY страницы');

		// Вторая ссылка на ту же таблицу даёт совпадение всех имён без изменения схемы и данных.
		// Так выявляем неуточнённые поля ещё до появления первого JOIN в простом справочнике.
		$query->leftJoin(['duplicate_columns'=>$query->modelClass::tableName()],'0=1');
		try {
			$query->createCommand()->queryAll();
		} catch (Exception $e) {
			throw new \RuntimeException('С дополнительным JOIN — '.($e->errorInfo[2]??$e->getMessage()),0,$e);
		}
		return $provider;
	}

	/** Генерирует независимые запросы фильтров и сортировок без привязки к данным справочника. */
	private function cases(Model $model,ActiveDataProvider $provider): iterable
	{
		$layouts=(new \ReflectionMethod($model,'search'))->getNumberOfParameters()>1 ? [null,[]] : [null];
		foreach ($model->safeAttributes() as $field) {
			// Ошибки записи диагностирует testSearchAttributesLoad до проверки SQL.
			if (!$model->canSetProperty($field)) continue;
			$params=$this->filterParams($model,$field);
			// Параметр из URL остаётся активным и после скрытия колонки.
			foreach ($layouts as $columns) {
				yield $field.($columns===null?'':' (скрыт)')=>[$params,$columns];
			}
		}
		if ($sort=$provider->getSort()) {
			foreach (array_keys($sort->attributes) as $field) {
				foreach ([$field,'-'.$field] as $order) {
					yield 'sort='.$order=>[[$sort->sortParam=>$order],null,$order];
				}
			}
		}
	}

	/**
	 * Собирает все ошибки класса за один прогон, указывая сценарий и параметр запроса.
	 * @dataProvider searchModels
	 */
	public function testSearchQueries(string $class): void
	{
		$original=Yii::$app->request->getQueryParams();
		$errors=[];
		try {
			foreach ($this->scenarioNames($class) as $scenario) {
				$model=new $class(['scenario'=>$scenario]);
				$provider=$this->checkQuery($model,[],null);
				foreach ($this->cases($model,$provider) as $label=>$arguments) {
					try {
						$this->checkQuery(new $class(['scenario'=>$scenario]),...$arguments);
					} catch (\Throwable $e) {
						// Ошибку MariaDB оставляем без многокилобайтного SQL со всеми связями.
						$message=$e instanceof Exception ? ($e->errorInfo[2]??$e->getMessage()) : $e->getMessage();
						$errors[]="$scenario / $label — $message";
					}
				}
			}
		} finally {
			Yii::$app->request->setQueryParams($original);
		}
		$this->assertEmpty($errors,implode("\n",$errors));
	}
}
