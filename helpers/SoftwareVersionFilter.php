<?php

namespace app\helpers;

/** Применяет условия одного формата к одной переданной сборщиком версии. */
final class SoftwareVersionFilter
{
	public const OPERATORS = ['='=>'=', '<'=>'<', '<='=>'≤', '>'=>'>', '>='=>'≥'];
	public const WORDS = ['='=>'=', '<'=>'ниже', '<='=>'не выше', '>'=>'выше', '>='=>'не ниже'];
	public const HOST_FIELDS = [
		'@os'=>['Дистрибутив ОС узла','distribution','Дистрибутив из карточки ОС.'],
		'@major'=>['Основной выпуск ОС узла','integer','Первое число версии ОС. Для Debian GNU/Linux 11 это 11.'],
	];

	/** Сравнивает значения согласно типу поля формата; null означает неподходящее значение. */
	private static function compare(string $type, string $a, string $b): ?int
	{
		if ($type === 'string') return strcmp($a, $b);
		if ($type === 'dpkg') return DpkgVersion::compare($a, $b);
		if ($type === 'distribution') return isset(\Yii::$app->params['soft.os_patterns'][$b]) ? strcmp($a, $b) : null;
		if ($type === 'version') return StringHelper::compareVersions($a, $b);
		if ($type !== 'integer' || !ctype_digit($a) || !ctype_digit($b)) return null;
		$a = ltrim($a, '0');
		$b = ltrim($b, '0');
		return (strlen($a) <=> strlen($b)) ?: strcmp($a, $b);
	}

	/** Проверяет структуру и значения введённых условий перед перебором установок. */
	public static function error(array $format, array $conditions): ?string
	{
		if (($format['mode'] ?? '') === 'full' && trim(is_string($conditions['full']['value'] ?? null) ? $conditions['full']['value'] : '') === '') {
			return 'Введите полную версию пакета.';
		}
		foreach ($conditions as $key=>$condition) {
			$field = self::HOST_FIELDS[$key] ?? $format['fields'][$key] ?? null;
			if (!$field || !is_array($condition) || !is_string($condition['value'] ?? null)
				|| !is_string($condition['op'] ?? null) || !isset(self::OPERATORS[$condition['op']])) {
				return 'Недопустимое условие сравнения.';
			}
			$value = trim($condition['value']);
			if ($field[1] === 'distribution' && $condition['op'] !== '=') return 'Для дистрибутива доступно только равенство.';
			if ($value !== '' && self::compare($field[1], $value, $value) === null) return 'Проверьте значение поля «'.$field[0].'».';
		}
		return null;
	}

	/** Проверяет формат и все заполненные условия на одной строке версии. */
	public static function matches(string $version, array $format, array $conditions, string $os=''): bool
	{
		if (!preg_match($format['pattern'], $version, $parts)) return false;
		if (isset($conditions['@os']) || isset($conditions['@major'])) {
			foreach (\Yii::$app->params['soft.os_patterns'] as $label=>$pattern) {
				if (!preg_match($pattern, $os, $host)) continue;
				$parts['@os'] = $label;
				$parts['@major'] = $host['major'] ?? null;
				break;
			}
		}
		foreach ($conditions as $key=>$condition) {
			$value = trim($condition['value']);
			if ($value === '') continue;
			if (!isset($parts[$key])) return false;
			$field = self::HOST_FIELDS[$key] ?? $format['fields'][$key];
			$cmp = self::compare($field[1], $parts[$key], $value);
			if ($cmp === null || !match ($condition['op']) {
				'='=>$cmp === 0, '<'=>$cmp < 0, '<='=>$cmp <= 0, '>'=>$cmp > 0, '>='=>$cmp >= 0,
				default=>false,
			}) return false;
		}
		return true;
	}
}
