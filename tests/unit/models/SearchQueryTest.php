<?php

namespace tests\unit\models;

use app\helpers\ModelHelper;
use Codeception\Test\Unit;
use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\Exception;
use yii\helpers\FileHelper;
use yii\validators\EachValidator;
use yii\validators\RangeValidator;

/** Проверяет разрешение имён в реальных запросах списков, в том числе при пустой выдаче. */
class SearchQueryTest extends Unit
{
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

	/** Непустой ввод активирует условие. Для проверки имён столбцов совпадения не нужны. */
	private function sample(Model $model,string $field): mixed
	{
		foreach ($model->getActiveValidators($field) as $validator) {
			if ($validator instanceof EachValidator) return [1];
			if ($validator instanceof RangeValidator) return $validator->range[0];
		}
		// Существующий id может загрузить связи записи в другие поля поисковой модели.
		return $field==='id' ? PHP_INT_MAX : '1';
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
		$query->limit(0)->createCommand()->queryAll();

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
			// В старых rules() встречаются удалённые поля и геттеры без сеттера.
			if (!$model->canSetProperty($field)) continue;
			$input=[$field=>$this->sample($model,$field)];
			$params=$model->formName()==='' ? $input : [$model->formName()=>$input];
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
			$model=new $class();
			foreach (array_keys($model->scenarios() ?: [Model::SCENARIO_DEFAULT=>[]]) as $scenario) {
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
