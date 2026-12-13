<?php

namespace app\models\base\traits;

use yii\base\InvalidConfigException;
use yii\db\ActiveQuery;
use yii\db\Query;

/** Пакетная подготовка связей страницы и иерархий с одним родителем. */
trait GridRelationsTrait
{
	/**
	 * Догружает путь по уровням и возвращает связанные модели последнего уровня.
	 * Разные экземпляры одного ID могут иметь разные заполненные связи.
	 */
	public static function loadRelatedModels(array $rows,string $path): array
	{
		foreach (explode('.',$path) as $relation) {
			// findWith('a.b') заново загружает a, даже если на странице отсутствует только b.
			// В одной вкладке у ОС и оборудования имена связей совпадают, а таблицы связей разные.
			$groups=[];
			foreach ($rows as $row) $groups[get_class($row)][]=$row;
			foreach ($groups as $class=>$group) {
				$missing=array_filter($group,static fn($row)=>!$row->isRelationPopulated($relation));
				if (!$missing) continue;
				// Родитель может быть обычным объектом или null. Используем и уже подготовленные строки.
				if ($relation===($group[0]->parentAttr??null)) $class::loadGridParents($group);
				else $class::find()->findWith([$relation],$missing);
			}
			$related=[];
			foreach ($rows as $row) {
				$value=$row->$relation;
				foreach (is_array($value) ? $value : [$value] as $item) {
					if ($item!==null) $related[spl_object_id($item)]=$item;
				}
			}
			$rows=$related;
		}
		return $rows;
	}

	/** Берём внешний ключ из linksSchema. Вычисляемый родитель без ссылки требует своего способа загрузки. */
	private function hierarchyParentKey(): string
	{
		$key=$this->attributeIsLoader($this->parentAttr);
		if (!$key || $this->attributeLinkClass($key)!==static::class) {
			throw new InvalidConfigException('Не задана ссылка на родителя в linksSchema модели '.static::class);
		}
		return $key;
	}

	/**
	 * Связывает строки с предками по уровням. Если указана связь, заканчивает подъём
	 * для каждой ветви на первом узле, у которого она заполнена.
	 */
	public static function loadGridParents(array $rows,?string $until=null): array
	{
		if (!$rows) return [];
		$first=reset($rows);
		$parent=$first->parentAttr;
		$key=$first->hierarchyParentKey();
		// Для поиска родителя достаточно одного объекта на ID. Для последующей подготовки
		// других связей нужны все экземпляры из разных выборок, как и в loadRelatedModels().
		$known=array_column($rows,null,'id');
		$instances=[];
		while ($rows) {
			foreach ($rows as $row) $instances[spl_object_id($row)]=$row;
			if ($until!==null) static::loadRelatedModels($rows,$until);
			$next=$ids=$link=[];
			foreach ($rows as $row) {
				if ($until!==null && $row->$until) continue;
				$id=$row->$key;
				$link[]=$row;
				if (!$id || isset($known[$id])) continue;
				// Соседняя колонка могла уже подготовить родителя вне текущей страницы.
				if ($row->isRelationPopulated($parent)) {
					if ($row->$parent) $next[$id]=$row->$parent;
				} else $ids[$id]=$id;
			}
			$ids=array_diff_key($ids,$next);
			if ($ids) $next+=static::find()->where(['id'=>$ids])->indexBy('id')->all();
			$known+=$next;
			foreach ($link as $row) {
				$row->populateRelation($parent,$row->$key!=$row->id ? ($known[$row->$key]??null) : null);
			}
			$rows=$next;
		}
		return $instances;
	}

	/**
	 * Добавляет preparePage по метаданным каталога. Раскладка определяет, какие обработчики
	 * запустятся. Собственная подготовка вычисляемой колонки имеет приоритет.
	 * @param string[]|null $only Ключи колонок, если остальные связи готовит сама выборка.
	 */
	public static function withGridRelations(array $columns,?array $only=null): array
	{
		$model=static::instance();
		foreach ($columns as $key=>$column) {
			// Как в DynaGridWidget::setColumnKeys, переносим все строковые определения в конец по порядку.
			if (is_string($column)) {
				unset($columns[$key]);
				$key=$column;
				$columns[$key]=$column=['attribute'=>$key];
			}
			if (isset($column['preparePage']) || ($only!==null && !in_array($key,$only,true))) continue;
			$field=$column['attribute']??$key;
			// Направление обхода собирательного поля задаёт сама модель.
			if ($model->attributeIsCollectable($field)) continue;
			$recursive=str_ends_with($field,'Recursive');
			$plain=$recursive ? substr($field,0,-strlen('Recursive')) : $field;
			$paths=$model->getAttributeJoins($field);
			// MoneyType читает валюту по пути из метаданных даже у обычного числового поля.
			$currency=$model->getAttributeData($field)['currencyPath']??null;
			if ($currency) $paths[]=$currency;
			if (!$paths) {
				$loader=$model->attributeLinkLoader($plain);
				if ($loader) $paths=[$loader];
				elseif ($model->attributeIsLoader($plain)) $paths=[$plain];
			}
			// Текст с {{PARENT}} использует тот же подъём, что и наследуемые ссылки.
			$inherited=$recursive || $model->attributeIsInheritable($field);
			if (!$paths && !$inherited) continue;
			$columns[$key]['preparePage']=static function (array $rows) use ($paths,$inherited): void {
				if ($inherited) $rows=static::loadGridParents($rows);
				foreach ($paths as $path) static::loadRelatedModels($rows,$path);
			};
		}
		return $columns;
	}

	/** UNION без ALL исключает повторный обход пересекающихся ветвей. */
	private static function descendantIds(Query $roots,Query $children,string $name,?Query $source=null): Query
	{
		$key=static::instance()->hierarchyParentKey();
		$children->select('child.id')->innerJoin($name,"$name.id=child.$key");
		$ids=(new Query())->select('id')->from($name);
		// В MariaDB оба CTE должны находиться в одном WITH.
		if ($source!==null) $ids->withQuery($source,'matched_nodes');
		return $ids->withQuery($roots->union($children),$name,true);
	}

	/**
	 * Связывает полные ветви через children, включая потомков за пределами страницы.
	 * Возвращает все экземпляры корней и найденных потомков для догрузки других связей.
	 */
	public static function loadGridBranches(array $rows): array
	{
		if (!$rows) return [];
		$key=static::instance()->hierarchyParentKey();
		$known=array_column($rows,null,'id');
		$ids=array_keys($known);
		$extra=static::find()->where(['id'=>static::treeIds($ids)])->andWhere(['not in','id',$ids])->all();
		$known+=array_column($extra,null,'id');
		// Порядок детей не зависит от сортировки строк, пересекающиеся ветви не дублируем.
		ksort($known,SORT_NUMERIC);
		$children=[];
		foreach ($known as $item) $children[$item->$key][]=$item;
		$instances=[];
		foreach (array_merge($rows,$extra) as $item) {
			$item->populateRelation('children',$children[$item->id]??[]);
			$instances[spl_object_id($item)]=$item;
		}
		return $instances;
	}

	/** ID корней и потомков. Для счётчика дерева обходим только прошедшие фильтр строки. */
	public static function treeIds(?array $rootIds=null,?ActiveQuery $source=null): Query
	{
		$key=static::instance()->hierarchyParentKey();
		$table=static::tableName();
		if ($source!==null) {
			// После alias() в SELECT используется псевдоним основной таблицы.
			$alias=array_key_first($source->getTablesUsedInFrom());
			$source=(clone $source)->select(["$alias.id","$alias.$key"]);
			$table='matched_nodes';
		}
		$roots=(new Query())->select('id')->from($table)
			->where($rootIds===null ? [$key=>null] : ['id'=>$rootIds]);
		$children=(new Query())->from(['child'=>$table]);
		return static::descendantIds($roots,$children,'tree_nodes',$source);
	}

	/** Фильтрует по ближайшей назначенной ссылке. Условие относится к таблице связанной модели. */
	public static function inheritedLinkIds(string $relation,array $condition): Query
	{
		$model=static::instance();
		$parent=$model->hierarchyParentKey();
		$key=$model->attributeIsLoader($relation);
		if (!$key || !$model->attributeIsInheritable($relation) || !str_ends_with($key,'_id')) {
			throw new InvalidConfigException('Ожидалась одиночная наследуемая ссылка '.static::class.'::'.$relation);
		}
		$target=$model->attributeLinkClass($key)::tableName();
		$table=static::tableName();
		// Корень без назначения тоже может пройти отрицательный фильтр или поиск пустого значения.
		$roots=(new Query())->select('node.id')->from(['node'=>$table])
			->leftJoin($target,"$target.id=node.$key")
			->where(['or',["node.$parent"=>null],['not',["$target.id"=>null]]])
			->andWhere($condition);
		// Как и при чтении *Recursive, ссылка на удалённую запись не прерывает наследование.
		$children=(new Query())->from(['child'=>$table])
			->leftJoin($target,"$target.id=child.$key")->where(["$target.id"=>null]);
		return static::descendantIds($roots,$children,'inherited_nodes');
	}
}
