<?php

namespace tests\unit\models;

use app\generation\ModelFactory;
use app\helpers\ModelHelper;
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

	/** Проверяем и специальные списки, и модуль расписаний, даже если в БД нет архивных строк. */
	public function testArchiveSwitchChangesQuery(): void
	{
		$ignored=[];
		foreach ($this->searchModels() as [$class]) {
			$model=new $class();
			if (!$model->canGetProperty('archived')) continue;
			$this->assertTrue($model->canSetProperty('archived'),$class);

			// Сравниваем SQL с подставленными параметрами. Число строк может совпадать.
			$model->archived=false;
			$active=$model->search([])->query->createCommand()->rawSql;
			$model=new $class();
			$model->archived=true;
			$all=$model->search([])->query->createCommand()->rawSql;
			if ($active===$all) $ignored[]=$class;
			// Поле из сохранённого URL не должно отменять режим контроллера и его обратный подсчёт.
			if ($model->isAttributeSafe('archived')) {
				foreach ([0=>$active,1=>$all] as $show=>$sql) {
					$model=new $class(['archived'=>(bool)$show]);
					$params=[$model->formName()=>['archived'=>1-$show]];
					if ($sql!==$model->search($params)->query->createCommand()->rawSql || (bool)$model->archived!==(bool)$show)
						$ignored[]=$class.' (форма)';
				}
			}
		}
		$this->assertEmpty($ignored,'Переключение архива не меняет SQL у '.implode(', ',$ignored));
	}

	/** Ошибка другого поля не должна возвращать архивные записи в действующую выборку. */
	public function testArchiveOnInvalidInput(): void
	{
		$ignored=[];
		foreach ([
			\app\models\CompsSearch::class=>'domain_id',
			\app\models\TechsSearch::class=>'places_id',
			\app\models\UsersSearch::class=>'Persg',
			\app\models\AclsSearch::class=>'id',
			\app\modules\schedules\models\SchedulesAclSearch::class=>'id',
		] as $class=>$field) {
			$sql=[];
			foreach ([false,true] as $show) {
				$model=new $class(['archived'=>$show]);
				$sql[]=$model->search([$model->formName()=>[$field=>'invalid']])->query->createCommand()->rawSql;
				$this->assertTrue($model->hasErrors($field));
			}
			if ($sql[0]===$sql[1]) $ignored[]=$class;
		}
		$this->assertEmpty($ignored,implode("\n",$ignored));
	}

	/** Включённый архив добавляет строки. Проверяем данные и у поисков с собственным actionIndex. */
	public function testArchiveIncludesActiveRows(): void
	{
		$errors=[];
		$history=[];
		$transaction=Yii::$app->db->beginTransaction();
		try {
			foreach ($this->searchModels() as [$class]) {
				$column=$class::getTableSchema()->getColumn('archived');
				if (!$column) continue;
				// Проверяем одну и ту же запись, чтобы остальные фильтры и связи были одинаковыми.
				$modelClass=get_parent_class($class);
				$row=ModelFactory::create($modelClass,['empty'=>true,'overrides'=>['archived'=>0]]);
				if (in_array($modelClass::tableName(),['networks','segments'],true)) {
					$history[$modelClass::tableName().'_history']=$row->id;
				}
				foreach ($column->allowNull ? [0,null,1] : [0,1] as $status) {
					$row->updateAttributes(['archived'=>$status]);
					foreach ([false,true] as $show) {
						$search=new $class(['archived'=>$show]);
						$query=$search->search([])->query;
						$query->andWhere([$modelClass::tableName().'.id'=>$row->id]);
						if ($query->exists()!==($show || !$status)) {
							$errors[]=$class.' archived='.var_export($status,true).' showArchived='.(int)$show;
						}
					}
				}
			}
		} finally {
			$transaction->rollBack();
			// В дампе история сетей и сегментов хранится в MyISAM и не откатывается.
			foreach ($history as $table=>$id) Yii::$app->db->createCommand()->delete($table,['master_id'=>$id])->execute();
		}
		$this->assertEmpty($errors,implode("\n",$errors));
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
