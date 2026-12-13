<?php


namespace app\helpers;

use yii\data\ArrayDataProvider;
use yii\data\BaseDataProvider;

if (!function_exists("array_is_list")) {
	function array_is_list(array $array): bool
	{
		$i = 0;
		foreach ($array as $k => $v) {
			if ($k !== $i++) {
				return false;
			}
		}
		return true;
	}
}

class ArrayHelper extends \yii\helpers\ArrayHelper
{
	/**
	 * Рекурсивно обходит древовидный массив и перекрывает значения по умолчанию кастомными
	 * @param $default array
	 * @param $custom array
	 * @return array
	 */
	public static function recursiveOverride($default,$custom) {
		if (is_null($custom)) return $default;
		$default=(array)$default;
		foreach ($custom as $key=>$value) {
			if (is_array($value)) {
				$is_list=array_is_list($value);
				$default[$key]=isset($default[$key])&&count($value)&&!$is_list?
					static::recursiveOverride($default[$key],$value):
					$value;
			} else {
				$default[$key]=$value;
			}
		}
		return $default;
	}

	/**
	 * Кастомизация исходного массива (в отличие от recursiveOverride не добавляет новых значений)
	 * @param array $default
	 * @param array $custom
	 * @return array
	 */
	public static function customize(array $default, array $custom): array
	{
		$result = [];
		foreach ($default as $k=>$v) {
			if (isset($custom[$k])) {
				if (is_array($v) && is_array($custom[$k])) {
					$result[$k] = static::recursiveOverride($v, $custom[$k]);
				} else {
					$result[$k] = $custom[$k];
				}
			} else {
				$result[$k] = $v;
			}
		}
		return $result;
	}
	
	
	/**
	 * Возвращает из массива элементов те, у которых field==value
	 * @param $array
	 * @param $field
	 * @param $value
	 * @return array
	 */
	public static function findByField($array,$field,$value) {
		$result=[];
		foreach ($array as $item) {
			if (
				(isset($item[$field]) && $item[$field]==$value)
				||
				(is_object($item)&&property_exists($item,$field) && $item->$field==$value)
			)
				$result[]=$item;
		}
		return $result;
	}
	
	/**
	 * Из переданного массива элементов удаляет те, у которых field==value
	 * @param $array
	 * @param $field
	 * @param $value
	 */
	public static function deleteByField(&$array,$field,$value) {
		foreach ($array as $key=>$item) {
			if (
				(isset($item[$field]) && $item[$field]==$value)
				||
				(is_object($item)&&property_exists($item,$field) && $item->$field==$value)
			)
				unset($array[$key]);
		}
	}
	
	
	/**
	 * Ищет значение в ассоциативном массиве, где ключи — регулярные выражения.
	 *
	 * @param array<string, mixed> $regexMap Ассоциативный массив вида [/regexp/ => значение]
	 * @param string $searchKey Строка, которую проверяем на соответствие ключам-регуляркам
	 * @return mixed|null Возвращает найденное значение или null, если совпадений нет
	 */
	public static function findByRegexKey(array $regexMap, string $searchKey, $default=null)
	{
		foreach ($regexMap as $regex => $value) {
			if (preg_match($regex, $searchKey)) {
				return $value;
			}
		}
		return $default;
	}
	
	/**
	 * Возвращает значение из древовидного архива
	 * или $default если значения нет
	 * @param array $array		исходный архив в котором ищем
	 * @param array|string $path		путь ['options','pluginOptions','multiple']
	 * @param null $default		значение если ничего не нашлось
	 * @return mixed|null
	 */
	public static function getTreeValue(array $array, $path, $default=null) {
		if (!is_array($path)) $path=explode('/',$path);
		//движемся от корня пути к концу
		for ($i=0;$i<count($path);$i++) {
			//на каждом этапе проверяем есть ли нужный элемент (директория/узел дерева)
			if (!isset($array[$path[$i]])) return $default; //если нет - отступаем на $default
			//иначе делаем chdir
			$array=$array[$path[$i]];
		}
		//если дошли до конца пути - возвращаем результат
		return $array;
	}
	
	/**
	 * Строит из пути и значения (['options','pluginOptions','multiple'],true)
	 * ветку вида ['options'=>['pluginOptions'=>['multiple'=>true]]]
	 * @param array|string $path
	 * @param mixed $value
	 * @return array
	 */
	public static function buildBranch($path,$value) {
		if (!is_array($path)) $path=explode('/',$path);
		//движемся от корня пути к концу
		$newBranch=[$path[count($path)-1]=>$value];
		
		for ($i=count($path)-2;$i>=0;$i--) {
			$newBranch=[$path[$i]=>$newBranch];
		}
		
		return $newBranch;
	}
	
	/**
	 * Записывает значение в древовидный архив
	 * @param array $array		исходный архив в котором ищем
	 * @param array $path		путь ['options','pluginOptions','multiple']
	 * @param mixed $value		значение если ничего не нашлось
	 * @return mixed|null
	 */
	public static function setTreeValue($array,$path,$value) {
		if (!count($path)) return $value;
		
		return self::recursiveOverride( //переписываем
			$array,						//исходный архив
			self::buildBranch(			//веткой построенной
				$path,					//из пути
				$value					//и значения
			)
		);
	}
	
	/**
	 * Записывает значение в древовидный архив
	 * @param array $array		исходный архив в котором ищем
	 * @param array $path		путь ['options','pluginOptions','multiple']
	 */
	public static function unsetTreeValue(array &$array,array $path) {
		if (!count($path)) return;
		$key=array_shift($path);
		//если мы обошли весь путь, то удаляем элемент
		if (!count($path)) {
			if (isset($array[$key]))
				unset ($array[$key]);
			return;
		}
		//иначе передаем рекурсивно ветвь и укороченный путь
		if (isset($array[$key]))
			self::unsetTreeValue($array[$key],$path);
	}
	
	/**
	 * Записывает значение по умолчанию в древовидный архив (если не установлено)
	 * @param array $array		исходный архив в котором ищем
	 * @param array $path		путь ['options','pluginOptions','multiple']
	 * @param mixed $value		значение если ничего не нашлось
	 * @return mixed|null
	 */
	public static function setTreeDefaultValue($array,$path,$value) {
		return self::recursiveOverride( //переписываем
			self::buildBranch(			//ветку построенную
				$path,					//из пути
				$value					//и значения по умолчанию
			),
			$array						//исходным архивом
		);
	}
	
	public static function implode($glue,$array,$keepEmpty=false){
		$cleaned=[];
		foreach ($array as $item) if ($keepEmpty||$item) $cleaned[]=$item;
		return implode($glue,$cleaned);
	}
	
	/**
	 * Split a string by a string.
	 *
	 * @link https://php.net/manual/en/function.explode.php
	 *
	 * @param string   $separator Разделитель
	 * @param string   $string Чего разделить
	 * @param int|null $limit Если аргумент limit является положительным, возвращаемый массив будет содержать
	 * максимум limit элементов, при этом последний элемент будет содержать остаток строки string.
	 * Если параметр limit отрицателен, то будут возвращены все компоненты, кроме последних -limit.
	 * Если limit равен нулю, то он расценивается как 1.
	 *
	 * @param bool     $trim
	 * @param bool     $keepEmpty
	 * @return string[] Если separator является пустой строкой (""), explode() выбрасывает ValueError.
	 * Если separator не содержится в string, и используется отрицательный limit, то будет возвращён пустой массив (array),
	 * иначе будет возвращён массив, содержащий string.
	 * Если значения separator появляются в начале или в конце string, указанные значения будут добавлены как пустое
	 * значение массива (array), либо в первой, либо в последней позиции возвращённого массива (array) соответственно.
	 */
	public static function explode(string $separator, string $string, $limit=null, $trim=true, $keepEmpty=false){
		if (!isset($string) || !isset($separator)) {
			return [];
		}
		$separator = (string)$separator;
		$string = (string)$string;
		$cleaned=[];
		foreach (isset($limit) ? explode($separator, $string, $limit) : explode($separator, $string) as $item) {
			if ($trim) $item=trim($item);
			if ($keepEmpty||$item) $cleaned[]=$item;
		}
		return $cleaned;
	}
	
	/**
	 * Переключает присутствие элемента в массиве (если не было - добавит, иначе уберет
	 * @param $array
	 * @param $item
	 * @return array
	 */
	public static function itemToggle($array,$item) {
		$pos=array_search($item,$array);
		if ($pos!==false) {
			unset($array[$pos]);
			return $array;
		}
		$array[]=$item;
		return $array;
	}
	
	/**
	 * Получить свойство объекта или поле массива
	 * @param      $obj
	 * @param      $field
	 * @param null $default
	 * @return mixed|null
	 */
	public static function getField($obj,$field,$default=null) {
		if (is_object($obj)) {
			return $obj->$field;
		}
		if (is_array($obj)) {
			if (isset($obj[$field]))
				return $obj[$field];
		}
		return $default;
	}
	
	/**
	 * Как и выше, только на вход подаем массив объектов на выходе получаем массив значений поля $field
	 * @param array  $objArray
	 * @param string $field
	 * @param null   $default
	 * @param bool   $skipMissing пропускать элементы, у которых поле $field не задано
	 * @return array
	 */
	public static function getArrayField(array $objArray, string $field, $default=null, $skipMissing=false) {
		$result=[];
		foreach ($objArray as $obj) {
			$value=static::getField($obj,$field,$default);
			if ($value!==$default || !$skipMissing) $result[]=$value;
		}
		return $result;
	}
	
	/**
	 * Проверяет что у $item все поля соответствуют фильтру [field1=>value1,field2=>value2]
	 * @param $item
	 * @param $filter
	 * @return bool
	 */
	public static function compareItemFields($item,$filter) {
		foreach ((array)$filter as $var => $value) {
			$testValue=static::getField($item,$var);
			if (is_array($testValue) || is_object($testValue)) {
				if (!static::compareItemFields($testValue,$value)) return false;
			} else {
				if ($testValue != $value) {
					//echo "$var: $testValue != $value\n";
					return false;
				}
			}
		}
		return true;
	}
	
	/**
	 * Поиск первого элемента массива содержащего в себе набор $search[ключ1=>значение1,...]
	 * @param $array array где искать
	 * @param $search array что искать
	 * @param $default mixed что вернуть если ничего не нашлось
	 * @return mixed
	 */
	public static function getItemByFields(array $array, array $search, $default=null) {
		foreach ($array as $item) {
			if (static::compareItemFields($item,$search)) return $item;
		}
		return $default;
	}

	/**
	 * Поиск элементов массива содержащих в себе набор $search[ключ1=>значение1,...]
	 * @param $array
	 * @param $search
	 * @return array
	 */
	public static function getItemsByFields($array,$search) {
		$result=[];
		foreach ($array as $item) {
			if (static::compareItemFields($item,$search)) $result[]=$item;
		}
		return $result;
	}
	
	/**
	 * Поиск элементов массива содержащих в себе набор $search[ключ1=>значение1,...]
	 * @param $array
	 * @param $search
	 * @return array
	 */
	public static function removeItemsByFields($array,$search) {
		$result=[];
		foreach ($array as $item) {
			if (!static::compareItemFields($item,$search)) $result[]=$item;
		}
		return $result;
	}
	
	/**
	 * Поиск элементов массива содержащих в себе набор $search[ключ1=>значение1,...]
	 * @param $array
	 * @param $search
	 * @param $value
	 */
	public static function setItemByFields(&$array,$search,$value) {
		foreach ($array as $i=>$item) {
			if (static::compareItemFields($item,$search)) {	//нашли
				$array[$i]=$value;	//заменили
				return;
			}
		}
		//на нашли - добавили
		$array[]=$value;
	}
	
	/**
	 * Объединение множеств (массивов со значениями)
	 * Добавляет значения одного массива в другой, если их там не было
	 * @param $a
	 * @param $b
	 * @return array
	 */
	public static function setsUnion($a,$b) {
		return array_unique(array_merge($a,$b));
	}
	
	/**
	 * Пересечение множеств
	 * @param $a
	 * @param $b
	 * @return array
	 */
	public static function setsIntersect($a,$b){
		return array_intersect($a,$b);
	}
	
	/**
	 * Вычитание множеств (вычесть $b из $a)
	 * @param $a
	 * @param $b
	 * @return array
	 */
	public static function setsDiff($a,$b) {
		return array_diff($a,$b);
	}
	
	/**
	 * Симметрическая разность множеств (объединение минус пересечение)
	 * @param $a
	 * @param $b
	 * @return array
	 */
	public static function setsSymDiff($a,$b) {
		return static::setsDiff(
			static::setsUnion($a,$b),
			static::setsIntersect($a,$b)
		);
	}
	
	/**
	 * Делает trim для всех элементов массива
	 * @param      $array
	 * @param      $characters
	 * @param bool $deleteEmpty удалять элементы массива если они стали пустыми после trim
	 * @return array
	 */
	public static function trimEach($array,$characters,$deleteEmpty=true) {
		$trimmed=[];
		foreach ($array as $i=>$item) {
			if (is_string($item)) {
				$item=StringHelper::trim($item,$characters);
				if (strlen($item) || !$deleteEmpty) {
					$trimmed[$i]=$item;
				}
			} else {
				$trimmed[$i]=$item;
			}
		}
		return $trimmed;
	}
	
	/**
	 * Собирает таблицу из полной выборки дерева, сохраняя порядок соседей из поиска.
	 * Для поддерева передаётся ID родителя первого узла, для полного дерева — null.
	 */
	public static function treeProvider(BaseDataProvider $source,?int $parentId=null): ArrayDataProvider
	{
		// В провайдере уже может быть закэширована одна страница. Читаем все строки с тем же фильтром.
		if ($source->getPagination()!==false) {
			$source=clone $source;
			$source->setPagination(false);
			$source->refresh();
		}
		$sorted=[];
		static::sortFlatTree(static::buildSortedTree($source->getModels(),root:$parentId),$sorted);
		return new ArrayDataProvider(['allModels'=>$sorted,'pagination'=>false]);
	}

	/**
	 * Из одномерного массива хранящего объекты, связанные в дерево через [parent_id=>id]
	 * Формирует многомерный массив в котором дочерние элементы складываются в поле $childrenAttr своих родителей
	 * Также каждому объекту добавляется поле $depthAttr c глубиной вложенности в дерево
	 * @param array  $elements исходный список элементов
	 * @param string $parentAttr
	 * @param string $childrenAttr
	 * @param string $depthAttr
	 * @param null   $root от какого предка строить дерево (null - отсутствие родителя)
	 * @param int    $depth какая глубина считается начальной
	 * @return array|mixed
	 */
	public static function buildSortedTree(
		array $elements,
		$parentAttr='parent_id',
		$childrenAttr='treeChildren',
		$depthAttr='treeDepth',
		$root=null,
	    $depth=0
	) {
		
		// Группируем элементы по parent_id ($parentAttr)
		// получаются группы потомков одного уровня с одним родителем
		$tree = [];
		foreach ($elements as $element) {
			$tree[$element->$parentAttr][] = $element;
		}
		
		// Рекурсивная функция сборки дерева с добавлением уровня вложенности
		$buildTree = function ($parentId, $depth = 0, $prefix=[]) use (
			&$buildTree,
			&$tree,
			&$prefixAttr,
			&$childrenAttr,
			&$depthAttr
		) {
			$sorted = $tree[$parentId] ?? [];
			$lastNode=null;
			foreach ($sorted as &$node) {			//каждому элементу в группе проставляем
				$node->$depthAttr = $depth;			//глубину
				$node->$childrenAttr = $buildTree($node->id, $depth + 1); //потомков
			}
			return $sorted;
		};
		
		return $buildTree($root,$depth);
	}
	
	/**
	 * Формирует из дерева плоский список, отсортированный для отображения в виде дерева
	 * @param array  $elements
	 * @param array  $sorted
	 * @param string $childrenAttr
	 * @param string $prefixAttr
	 * @param array  $prefix
	 */
	public static function sortFlatTree(
		array $elements,
		array &$sorted,
		$childrenAttr='treeChildren',
		$prefixAttr = 'treePrefix',
		$prefix = ''
	) {
		$count = count($elements);
		foreach ($elements as $index => $node) {
			$isLast = ($index === $count - 1);
			
			// Формируем префикс для текущего элемента
			$node->$prefixAttr = $prefix . ($isLast ? '└' : '├');
			
			$sorted[] = $node;
			
			// Формируем префикс для потомков
			$newPrefix = $prefix. ($isLast || !$node->treeDepth ? ' ' : '│');
			
			static::sortFlatTree($node->$childrenAttr, $sorted, $childrenAttr, $prefixAttr, $newPrefix);
		}
	}
}
