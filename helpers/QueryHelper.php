<?php


namespace app\helpers;


use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\ActiveQuery;
use yii\db\Expression;
use yii\helpers\StringHelper;

/** Условия фильтрации, разбор поисковых выражений и связи для сортировки списков. */
class QueryHelper
{
	/**
	 * Поиск во вложенной таблице. Обязательные поля задаёт контроллер карточки.
	 * @param array $params Параметры запроса с пользовательскими фильтрами.
	 * @param array $context Поля модели поиска из карточки, включая недоступные через load().
	 * @param mixed ...$options Дополнительные аргументы search(), например раскладка и ID грида.
	 */
	public static function searchInContext(Model $search,array $params,array $context,...$options): ActiveDataProvider
	{
		$form=$search->formName();
		// Вкладки подчиняются переключателю карточки, даже если у самого поиска другой дефолт.
		if ($search->canSetProperty('archived')) {
			$context+=['archived'=>(bool)($params['showArchived']??false)];
		}
		// В запросе могут быть поля нескольких вкладок. Меняем только локальную копию своей формы.
		$params[$form]=array_diff_key((array)($params[$form]??[]),$context);
		$missing=false;
		foreach ($context as $field=>$value) {
			// andFilterWhere пропускает пустые значения. Ноль и false остаются значимыми.
			if ($value===null || $value===[] || (is_string($value) && trim($value)==='')) $missing=true;
			$search->$field=$value;
		}
		$provider=$search->search($params,...$options);
		if ($missing || $search->hasErrors()) {
			// При ошибке search() может вернуть весь каталог вместе с уже подсчитанным totalCount.
			$provider->query->emulateExecution();
			$provider->refresh();
		}
		return $provider;
	}

	/** Загружает фильтры, сохраняя режим архива, заданный контроллером для списка или счётчика. */
	public static function loadGridFilters(Model $search,array $params): void
	{
		// Вне грида остаётся совместимость с формами, передающими archived напрямую.
		if (isset($search->archived)) unset($params[$search->formName()]['archived']);
		$search->load($params);
	}

	/** Ограничивает запрос списка или связи до подсчёта строк. Основная таблица без псевдонима. */
	public static function filterArchived(ActiveQuery $query, ?bool $showArchived): void
	{
		if ($showArchived) return;
		$class=$query->modelClass;
		// Вычисляемый признак (например, состояние оборудования) определяет сама модель.
		if (method_exists($class,'applyActiveScope')) {
			$class::applyActiveScope($query);
		} elseif ($class::getTableSchema()->getColumn('archived')) {
			$field=$class::tableName().'.archived';
			// Старые записи с NULL считаем действующими.
			$query->andWhere(["IFNULL($field,0)"=>0]);
		}
	}

	/**
	 * Подключает связи для непустых полей поиска. Ноль и false тоже могут быть условиями.
	 * @param array<string,string|string[]> $relations Поле фильтра => путь или несколько путей Yii.
	 */
	public static function joinForFilter(ActiveQuery $query,Model $search,array $relations): void
	{
		$paths=[];
		foreach ($relations as $field=>$links) {
			$value=$search->$field;
			if ($value===null || $value==='' || $value===[]) continue;
			foreach ((array)$links as $path) $paths[$path]=$path;
		}
		// Только отбор. Содержимое ячеек загружается отдельно и не ограничивается совпадениями.
		if ($paths) $query->joinWith(array_values($paths),false);
	}

	/**
	 * Описывает одиночные сортировки Yii с однозначным порядком строк на границах страниц.
	 * @param array<string,string> $columns Атрибут грида => поле таблицы или SQL-выражение.
	 * @param string $key Уникальный ключ строки с именем таблицы.
	 * @return array Атрибуты для Sort с выключенным enableMultiSort.
	 */
	public static function stableSortAttributes(array $columns,string $key): array
	{
		$attributes=[];
		foreach ($columns as $name=>$column) {
			// Направление меняется у выбранного поля. Равные значения всегда упорядочены по ключу.
			$attributes[$name]=[
				'asc'=>[$column=>SORT_ASC]+[$key=>SORT_ASC],
				'desc'=>[$column=>SORT_DESC]+[$key=>SORT_ASC],
			];
		}
		return $attributes;
	}

	/**
	 * Присоединяет к запросу страницы только связи выбранной сортировки.
	 * Для коллекции вызывающий поиск должен обеспечить уникальность строк до LIMIT.
	 * @param array<string,string|string[]> $relations Атрибут сортировки => путь связи Yii.
	 */
	public static function joinForSort(ActiveDataProvider $provider, array $relations): void
	{
		$sort=$provider->getSort();
		if (!$sort) return;
		// В подзапросе отбора и в with() могут быть те же связи, но ORDER BY их не видит.
		$joins=array_intersect_key($relations,$sort->getAttributeOrders());
		foreach ($joins as $paths) $provider->query->joinWith((array)$paths,false);
	}

	public static $stringSearchHint='Можно делать сложные запросы, используя служебные знаки:'.
	'<ul>'.
	'<li><strong>|</strong> (вертикальная черта) - ИЛИ</li>'.
	'<li><strong>&amp;</strong> (амперсанд/and) - И</li>'.
	'<li><strong>!</strong> (восклицательный зн.) - НЕ</li>'.
	'</ul>'.
	'Можно также использовать следующие подстановки:'.
	'<ul>'.
	'<li><strong>*</strong> (звездочка) - должно присутствовать любое непустое значение</li>'.
	'<li><strong>-</strong> (минус) - отсутствовать какое-либо значение</li>'.
	'</ul>'.
	'<i>Примеры:<br />'.
	'<strong>Siemens &amp; !NX &amp; !teamcenter</strong> - Siemens, но не NX и не Teamcenter<br/>'.
	'<strong>Debian | Ubuntu</strong> - Debian или Ubuntu<br/>'.
	'</i>';

	public static $numberSearchHint='Можно делать сложные запросы, используя служебные знаки:'.
	'<ul>'.
		'<li><strong>|</strong> (вертикальная черта) - ИЛИ</li>'.
		'<li><strong>&amp;</strong> (амперсанд/and) - И</li>'.
		'<li><strong>&lt;</strong> (знак "меньше") - МЕНЬШЕ ЧЕМ</li>'.
		'<li><strong>&gt;</strong> (знак "больше") - БОЛЬШЕ ЧЕМ</li>'.
		'<li><strong>*</strong> (звездочка) - должно присутствовать любое непустое значение</li>'.
		'<li><strong>-</strong> (минус) - значение отсутствует</li>'.
	'</ul>'.
	'<i>Примеры:<br />'.
		'<strong>&lt;1000|&gt;50000</strong> - меньше 1000 или больше 50000<br/>'.
		'<strong>&gt;10000&amp;&lt;20000</strong> - больше 10000, но меньше 20000<br/>'.
	'</i>';

	public static $dateSearchHint='Можно делать сложные запросы, используя служебные знаки:'.
	'<ul>'.
		'<li><strong>|</strong> (вертикальная черта) - ИЛИ</li>'.
		'<li><strong>&amp;</strong> (амперсанд/and) - И</li>'.
		'<li><strong>&lt;</strong> (знак "меньше") - МЕНЬШЕ ЧЕМ</li>'.
		'<li><strong>&gt;</strong> (знак "больше") - БОЛЬШЕ ЧЕМ</li>'.
		'<li><strong>*</strong> (звездочка) - должно присутствовать любое непустое значение</li>'.
		'<li><strong>-</strong> (минус) - дата или время отсутствуют</li>'.
	'</ul>'.
	'Если время не подставлено, то считается 00:00:00'.
	'<i>Примеры:<br />'.
		'<strong>&lt;2020-01-01|&gt;2021-12-31</strong> - меньше 2020-01-01 или больше 2021-12-31<br/>'.
		'<strong>&gt;2021-05-01&amp;&lt;2021-05-09 23:59:59</strong> - в интервале от 2021-05-01 до 2021-05-09 включительно<br/>'.
	'</i>';

	private static $symbolEscapes=[
		'!'=>'###EXCLAMATION###',
		'|'=>'###BOOEANOR###',
		'&'=>'###BOOEANAND###',
		'^'=>'###LINESTART###',
		'$'=>'###LINEEND###',
	];

	/**
	 * Заменяет экранированные символы на служебные макросы
	 * таким образом в строке остаются только неэкранированные служебные символы
	 * @param $string
	 * @return string
	 */
	private static function escapedStringToMacro($string) {
		foreach (static::$symbolEscapes as $symbol => $macro)
			$string=str_replace('\\'.$symbol,$macro,$string);

		return $string;
	}

	/**
	 * Если в качестве параметра не строка а массив вроде [or,param1,param2],
	 * то нам надо  на входящие параметры [like,[or,param1,param2],value1]
	 * выдать [or,[like,param1,value1],[like,param2,value1]]
	 * @param $operator
	 * @param $param
	 * @param $token
	 */
	static function parseArrayInParam($operator,$param,$token) {
		//var_dump($param);
		//return '0=1';
		if (is_array($param) && count($param)>2) {
			//первый элемент - оператор объединения
			$paramOperator=reset($param);
			$condition=[$paramOperator,];
			//перебираем остальные значения массива
			while (false!==($subParam=next($param))) {
				$condition[]=[$operator,$subParam,$token,false];
			}
			return $condition;
		}
		return [$operator,$param,$token,false];
	}

	/**
	 * Обработка строчного токена (like или not like)
	 * @param mixed $token с чем сравнивать
	 * @param mixed $param параметр по которому ищем,
	 * 					можно передавать выражение ['or','responsible.Ename','support.Ename']
	 * @return array
	 */
	static function likeToken($token,$param) {
		if (!strlen($token)) return ['like',$param,$token];
		$tokenParse=true;
		if (strpos($token,'!')===0 || $token==='-') {
			$operator='not like';
			if ($token=='-') {
				$token='%_%';
				$tokenParse=false; //токен
			} else
				$token=trim(substr($token,1));
			//Если мы ищем когда должно быть не похоже - то это каждое поле
			if (is_array($param) && isset($param[0]) && $param[0]==='AND/OR')
				$param[0]='AND';
		} else {
			$operator='like';
			//Если мы ищем когда должно быть похоже - то это любое поле
			if (is_array($param) && isset($param[0]) && $param[0]==='AND/OR')
				$param[0]='OR';
		}

		if ($token==='*') {
			$token='%_%';
			$tokenParse=false;
		}

		if ($tokenParse) {
			if (strpos($token,'^')===0) {
				$token=substr($token,1);
			} else $token='%'.$token;

			if (strpos($token,'$')===strlen($token)-1) {
				$token=substr($token,0,strlen($token)-1);
			} else $token=$token.'%';
		}

		//return [$operator,$param,static::macroStringToUnescape($token),false];
		return static::parseArrayInParam($operator,$param,static::macroStringToUnescape($token));
	}


	static function lessOrGreaterToken($token,$param) {
		if (substr($token,0,1)=='>') {
			$operator='>';
			$token=substr($token,1);
		} elseif (substr($token,0,1)=='<') {
			$operator='<';
			$token=substr($token,1);
		} else {
			$operator='like';
		}

		return [$operator,$param,static::macroStringToUnescape($token)];
	}

	/**
	 * Заменяет служебные макросы из функции выше обратно в служебные символы
	 * @param $string
	 * @return string
	 */
	private static function macroStringToUnescape($string) {
		foreach (static::$symbolEscapes as $symbol => $macro)
			$string=str_replace($macro,$symbol,$string);

		return $string;
	}

	/**
	 * Что я бл.дь тут понаделал без комментариев. Вроде работает но как?
	 * вроде как разбивает строку с & или | на токены с нужным оператором
	 * @param $string
	 * @param $param
	 * @param $tokenParser string|string[] в какое правило заворачивать полученные элементы запроса
	 * @return array
	 */
	public static function tokenizeString($string,$param,$tokenParser) {
		$string=static::escapedStringToMacro($string);

		if (strpos($string,'&')!==false) {
			$tokens=StringHelper::explode($string,'&',true,true);
			$tokensOperator='AND';
		} elseif (strpos($string,'|')!==false) {
			$tokens=StringHelper::explode($string,'|',true,true);
			$tokensOperator='OR';
		} else {
			//простой вариант
			return $tokenParser($string,$param);
		}

		$subQueries=[];

		foreach ($tokens as $token) if (strlen($token)){
			$subQueries[]=$tokenParser($token,$param);
		}

		return array_merge([$tokensOperator],$subQueries);

	}

	/**
	 * Преобразует LIKE-шаблон (% и _ как подстановки) в регулярное выражение
	 * @param $pattern string
	 * @return string
	 */
	private static function likePatternToRegex($pattern) {
		//preg_quote не экранирует % и _, поэтому после него их можно заменить на regex-подстановки
		return '/^'.str_replace(['%','_'],['.*','.'],preg_quote($pattern,'/')).'$/uis';
	}

	/**
	 * Обработка строчного токена в PHP-предикат (зеркало likeToken для проверки на стороне PHP)
	 * @param $token string токен поиска
	 * @param $param mixed не используется (сигнатура для tokenizeString)
	 * @return \Closure fn(string $subject):bool
	 */
	static function matchToken($token,$param) {
		if (!strlen($token)) return function($subject){return true;};
		$negate=false;
		$tokenParse=true;
		if (strpos($token,'!')===0 || $token==='-') {
			$negate=true;
			if ($token=='-') {
				$token='%_%';
				$tokenParse=false;
			} else
				$token=trim(substr($token,1));
		}

		if ($token==='*') {
			$token='%_%';
			$tokenParse=false;
		}

		if ($tokenParse) {
			if (strpos($token,'^')===0) {
				$token=substr($token,1);
			} else $token='%'.$token;

			if (strpos($token,'$')===strlen($token)-1) {
				$token=substr($token,0,strlen($token)-1);
			} else $token=$token.'%';
		}

		$regex=static::likePatternToRegex(static::macroStringToUnescape($token));
		return function($subject) use ($regex,$negate) {
			$match=(bool)preg_match($regex,(string)$subject);
			return $negate ? !$match : $match;
		};
	}

	/**
	 * Сворачивает дерево предикатов от tokenizeString в один предикат
	 * @param $tree \Closure|array \Closure или [AND|OR,\Closure,...]
	 * @return \Closure fn(string $subject):bool
	 */
	private static function compileMatchTree($tree) {
		if ($tree instanceof \Closure) return $tree;
		$operator=array_shift($tree);
		return function($subject) use ($operator,$tree) {
			foreach ($tree as $matcher) {
				if ($operator==='AND') {
					if (!$matcher($subject)) return false;
				} else {
					if ($matcher($subject)) return true;
				}
			}
			return $operator==='AND';
		};
	}

	/**
	 * Компилирует строку поиска в PHP-предикат fn(string):bool по той же грамматике,
	 * что и querySearchString (&, |, !, ^, $, *, -, экранирование через \).
	 * Нужен, когда совпадение отобранных SQL-запросом строк надо перепроверить на
	 * стороне PHP (например, показать найденные фильтром строки отпечатка в ячейке грида).
	 * Отличие от SQL: регистр сравнивается через mb-регистр без нюансов collation (е≠ё и т.п.)
	 * @param $string string строка поиска
	 * @return \Closure fn(string $subject):bool
	 */
	public static function stringMatcher($string) {
		return static::compileMatchTree(
			static::tokenizeString($string??'',null,[static::class,'matchToken'])
		);
	}

	/**
	 * Есть ли в строке поиска хоть один позитивный токен (не отрицание и не подстановка).
	 * Матчер по чисто негативному запросу (вроде "!chrome") совпадает почти с любой строкой -
	 * для подсветки найденного такой фильтр бесполезен
	 * @param $string string строка поиска
	 * @return bool
	 */
	public static function hasPositiveTokens($string) {
		$string=static::escapedStringToMacro($string??'');
		foreach (preg_split('/[&|]/',$string) as $token) {
			$token=trim($token);
			if (!strlen($token)) continue;
			if ($token==='-' || $token==='*') continue;
			if (strpos($token,'!')===0) continue;
			return true;
		}
		return false;
	}

	/**
	 * @param $param string|array параметр по которому ищем,
	 * 					можно передавать выражение ['or','responsible.Ename','support.Ename']
	 * @param $string string значение которое должны принять параметры
	 * @return array
	 */
	public static function querySearchString($param,$string) {
		//var_dump(static::tokenizeString($string,$param,[static::class,'likeToken']));
		//return [];
		return static::tokenizeString($string??'',$param,[static::class,'likeToken']);
	}


	/**
	 * Возвращает условие наличия значения для * или -. Для прочих значений возвращает null.
	 */
	public static function valuePresenceCondition(string $column, mixed $value): ?array {
		$token=is_string($value)?trim($value):null;
		// Expression сохраняет SQL NULL при вызове andFilterWhere(), который удаляет PHP null.
		return match ($token) {
			'*' => ['is not',$column,new Expression('NULL')],
			'-' => ['is',$column,new Expression('NULL')],
			default => null,
		};
	}

	/**
	 * Разбирает фильтр числа, даты или времени, включая * и - в выражениях с & и |.
	 * @param string $param колонка поиска
	 * @param string|null $string строка поиска
	 * @param callable|null $tokenParser обработчик обычного токена, если у поля свой поиск
	 * @return array условие Yii2 Query Builder
	 */
	public static function querySearchNumberOrDate($param,$string,?callable $tokenParser=null): array {
		$tokenParser ??= [static::class,'lessOrGreaterToken'];
		return static::tokenizeString($string??'',$param,static function ($token,$column) use ($tokenParser) {
			return static::valuePresenceCondition($column,$token) ?? $tokenParser($token,$column);
		});
	}
}
