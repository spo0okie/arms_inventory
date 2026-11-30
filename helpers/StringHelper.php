<?php

namespace app\helpers;

use yii\helpers\BaseStringHelper;
use yii\helpers\Inflector;

class StringHelper extends BaseStringHelper {

	/** Сравнивает версии в естественном порядке, например 1.8 < 1.18 и 1.2-9 < 1.2-10. */
	public static function compareVersions(string $left, string $right): int
	{
		// Сохраняем разделители и буквенные части версии при сравнении числовых фрагментов.
		return strnatcmp($left, $right);
	}

	/** транслитерация кириллицы в латиницу (админская конвенция, не ГОСТ) */
	const TRANSLIT_RU = [
		'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e',
		'ё' => 'e', 'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'i', 'к' => 'k',
		'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r',
		'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c',
		'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '', 'ы' => 'y', 'ь' => '',
		'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
	];

	/**
	 * Транслитерация в нижний регистр латиницы: кириллица по таблице
	 * TRANSLIT_RU (ъ/ь отбрасываются), остальные символы просто приводятся
	 * к нижнему регистру. Используется генерацией логинов AD
	 * (AdUserProvider::suggestLogin) - «Щукин» -> «schukin».
	 */
	public static function translit(string $text): string
	{
		return strtr(mb_strtolower($text), static::TRANSLIT_RU);
	}

	/**
	 * Формирует имя класса контроллера на основе имени класса модели.
	 * Поддерживает как приложение (app\models\Foo -> app\controllers\FooController),
	 * так и модули (app\modules\api\models\Bar -> app\modules\api\controllers\BarController).
	 * @param string $fqcn Полное имя класса модели.
	 * @return string Имя класса контроллера.
	 */
	public static function class2Controller(string $fqcn):string
	{
		// Пытаемся найти models\ в пути и заменить на controllers\
		if (preg_match('#^(.*)\\\\models\\\\([^\\\\]+)$#', $fqcn, $m)) {
			return $m[1] . '\\controllers\\' . $m[2] . 'Controller';
		}
		// Fallback для случаев, когда нет models/ в пути
		return 'app\\controllers\\' . static::className($fqcn) . 'Controller';
	}
	
	/**
	 * Возвращает короткое имя класса без namespace
	 * @param $fqcn
	 * @return mixed|string
	 */
	public static function className($fqcn) {
		$tokens=explode('\\',$fqcn);
		return end($tokens);
	}
	
	/**
	 * Конвертирует app\models\OrgStruct в org-struct
	 * @param $fqcn
	 * @return string
	 */
	public static function class2Id($fqcn) {
		return Inflector::camel2id(static::className($fqcn));
	}

	/**
	 * путь до views файлов контроллера для модели (для рендера)
	 * Конвертирует app\models\OrgStruct -> views/org-struct
	 * Конвертирует app\modules\schedules\models\OrgStruct -> modules/schedules/views/org-struct
	 * @param $fqcn
	 * @return string
	 */
	public static function class2ViewsPath($fqcn) {
		$tokens=explode('\\',$fqcn);
		$pathTokens=['@app'];
		if ($tokens[0]=='app') array_shift($tokens); else throw new \Exception("Invalid model FQCN: $fqcn", 1);
		if ($tokens[0]=='modules') {
			$pathTokens[]=array_shift($tokens); //modules
			$pathTokens[]=array_shift($tokens); //schedules
		} elseif ($tokens[0]=='models') {
			array_shift($tokens); //models
		} else {
			throw new \Exception("Invalid model FQCN: $fqcn", 1);
		}
		
		$className=array_pop($tokens);
		$pathTokens[]='views';
		$pathTokens[]=Inflector::camel2id($className);
		return implode('/',$pathTokens);
	}
	
	//признак, что это слово исключение в множественном числе
	public static function pluralSpecial($word) {
		if (array_search(strtolower($word),array_values(Inflector::$specials))!==false)
			return true;
		return false;
	}
	
	//тоже что и в inflector, но проверяет что это не множественное слово-исключение
	public static function pluralize($word) {
		if (static::pluralSpecial($word)) return $word;
		return Inflector::pluralize($word);
	}
	
	/**
	 * Конвертирует acl_list_ids => aclList
	 * если нет суффиксов _id / _ids, то возвращает NULL
	 * @param $attr
	 * @return string
	 */
	public static function linkId2Getter($attr) {
		if (substr($attr,strlen($attr)-3)=='_id') {
			return lcfirst(Inflector::singularize(Inflector::camelize(substr($attr,0,strlen($attr)-3))));
		}
		
		if (substr($attr,strlen($attr)-4)=='_ids') {
			return lcfirst(static::pluralize(Inflector::camelize(substr($attr,0,strlen($attr)-4))));
		}
		
		return null;
	}
	
	/**
	 * Как uc_first, только для utf-8
	 * @param        $string
	 * @param string $encoding
	 * @return string
	 */
	public static function mb_ucfirst($string, $encoding='UTF-8')
	{
		$firstChar = mb_substr($string, 0, 1, $encoding);
		$then = mb_substr($string, 1, null, $encoding);
		return mb_strtoupper($firstChar, $encoding) . $then;
	}

	/**
	 * Как lc_first, только для utf-8
	 * @param        $string
	 * @param string $encoding
	 * @return string
	 */
	public static function mb_lcfirst($string, $encoding='UTF-8')
	{
		$firstChar = mb_substr($string, 0, 1, $encoding);
		$then = mb_substr($string, 1, null, $encoding);
		return mb_strtolower($firstChar, $encoding) . $then;
	}
	
	/**
	 * Делает trim, только в качестве символов для удаления можно передать массив со словами
	 * @param $string string
	 * @param $characters string|array
	 * @return string
	 */
	public static function trim(string $string,$characters) {
		if (is_string($characters)) {
			return trim($string,$characters);
		}
		
		if (!is_array($characters))
			return $string;
		
		foreach ($characters as $character) {
			$charLen=strlen($character);
			if (StringHelper::startsWith($string,$character)) {
				$string=substr($string,$charLen);
			}
			
			if (StringHelper::endsWith($string,$character)) {
				$string=substr($string,0,strlen($string)-$charLen);
			}
		}
		return $string;
	}
	
	/**
	 * Разбиваем строку в массив токенов
	 * Опционально делаем trim токенов
	 * Опционально пропускаем пустые
	 * Опционально добавляем сами разделители в токены
	 *
	 * @param string $string String to be exploded.
	 * @param string|array $delimiter Разделитель, можно передать массив вида [' ',"\t",'--']
	 * @param mixed $trim Whether to trim each element. Can be:
	 *   - boolean - to trim normally;
	 *   - string - custom characters to trim. Will be passed as a second argument to `trim()` function.
	 *   - callable - will be called for each value instead of trim. Takes the only argument - value.
	 * @param bool $skipEmpty Whether to skip empty strings between delimiters. Default is false.
	 * @param bool $keepDividers добавлять разделители в качестве токенов
	 * @return array
	 * @since 2.0.4
	 */
	public static function explode($string, $delimiter = ',', $trim = true, $skipEmpty = false, $keepDividers = false) {
		$string=$string??'';	//null (пустые фильтры/атрибуты) разбираем как пустую строку
		if (is_string($delimiter))
			return parent::explode($string, $delimiter, $trim, $skipEmpty);
		
		$result=[$string];
		foreach ($delimiter as $item) {
			$dLen=strlen($item);
			$exploded=[];
			foreach ($result as $token) {
				while (($pos=strpos($token,$item))!==false) {
					$exploded[]=substr($token,0,$pos);
					if ($keepDividers) $exploded[]=$item;
					$token=substr($token,$pos+$dLen);
				}
				$exploded[]=$token;
			}
			$result=$exploded;
		}
		
		if ($trim !== false) {
			if ($trim === true) {
				$trim = 'trim';
			} elseif (!is_callable($trim)) {
				$trim = function ($v) use ($trim) {
					return trim($v, $trim);
				};
			}
			$result = array_map($trim, $result);
		}
		
		if ($skipEmpty) {
			// Wrapped with array_values to make array keys sequential after empty values removing
			$result = array_values(array_filter($result, function ($value) {
				return $value !== '';
			}));
		}
		
		return $result;
	}
	
	/**
	 * Убирает префикс из строки, если он там есть
	 * @param $string
	 * @param $prefix
	 * @return false|mixed|string
	 */
	public static function removePrefix($string, $prefix='action')
	{
		if (static::startsWith($string, $prefix)) {
			$string = substr($string, strlen($prefix));
		}
		return $string;
	}
	
	/**
	 * Убирает суффикс из строки, если он там есть
	 * @param $string
	 * @param $suffix
	 * @return false|mixed|string
	 */
	public static function removeSuffix($string,$suffix='Recursive')
	{
		if (static::endsWith($string,$suffix))
			$string=substr($string,0,strlen($string)-strlen($suffix));
		return $string;
	}

	/**
	 * Добавляет элемент к строке, содержащей несколько элементов через разделитель
	 *
	 * @param string $string Исходная строка с элементами
	 * @param string ...$elements Элементы для добавления
	 * @param string $delimiter Разделитель элементов (по умолчанию запятая)
	 * @return string Строка с добавленным элементом
	 * 
	 */
	public static function appendToDelimitedString(string $string, string $delimiter, string ...$elements): string
	{
		if ($string !== '') {
			array_unshift($elements, $string);
		}
		
		return ArrayHelper::implode($delimiter, $elements);
	}
	
	
}
