<?php

namespace app\helpers;

/** Применяет условия одного формата к одной переданной сборщиком версии. */
final class SoftwareVersionFilter
{
	public const OPERATORS = ['='=>'=', '<'=>'<', '<='=>'≤', '>'=>'>', '>='=>'≥', 'range'=>'...'];
	public const WORDS = ['='=>'=', '<'=>'ниже', '<='=>'не выше', '>'=>'выше', '>='=>'не ниже'];
	public const HOST_FIELDS = [
		'@os'=>['Дистрибутив ОС','distribution','Сверяется с самой ОС'],
		'@major'=>['Версия дистр.','integer','Также из картчки ОС'],
	];

	/** Сравнивает значения согласно типу поля формата; null означает неподходящее значение. */
	private static function compare(string $type, string $a, string $b): ?int
	{
		if ($type === 'string') return strcmp($a, $b);
		if ($type === 'dpkg') return DpkgVersion::compare($a, $b);
		if ($type === 'rpm') return RpmVersion::compare($a, $b);
		if ($type === 'numeric') {
			$left = self::numericParts($a);
			$right = self::numericParts($b);
			return $left === null || $right === null ? null : $left <=> $right;
		}
		if ($type === 'semver') return SemVer::compare($a, $b);
		if ($type === 'distribution') return isset(\Yii::$app->params['soft.os_patterns'][$b]) ? strcmp($a, $b) : null;
		if ($type === 'version') return StringHelper::compareVersions($a, $b);
		if ($type !== 'integer' || !ctype_digit($a) || !ctype_digit($b)) return null;
		$a = ltrim($a, '0');
		$b = ltrim($b, '0');
		return (strlen($a) <=> strlen($b)) ?: strcmp($a, $b);
	}

	/** Разбирает 2–4 числовых компонента в пределах Int32 по порядку System.Version. */
	private static function numericParts(string $value): ?array
	{
		if (!preg_match('/\A[0-9]+(?:\.[0-9]+){1,3}\z/', $value)) return null;
		$parts = [];
		foreach (explode('.', $value) as $part) {
			$part = ltrim($part, '0');
			if (strlen($part) > 10 || (strlen($part) === 10 && strcmp($part, '2147483647') > 0)) return null;
			$parts[] = (int)$part;
		}
		// Пропущенный компонент младше нуля: 1.2 < 1.2.0.
		return array_pad($parts, 4, -1);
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
			$value = self::bound($field[1], $condition['value']);
			if ($field[1] === 'distribution' && $condition['op'] !== '=') return 'Для дистрибутива доступно только равенство.';
			if ($condition['op'] === 'range') {
				if (!is_string($condition['end'] ?? null) || trim($condition['end']) === '' || $value === '')
					return 'Заполните обе границы поля «'.$field[0].'».';
				if (!in_array($condition['lowerOp'] ?? null, ['>', '>='], true)
					|| !in_array($condition['upperOp'] ?? null, ['<', '<='], true)) return 'Укажите включённость обеих границ.';
				$order = self::compare($field[1], $value, self::bound($field[1], $condition['end']));
				if ($order === null) return 'Проверьте границы поля «'.$field[0].'».';
				if ($order > 0 || ($order === 0 && ($condition['lowerOp'] === '>' || $condition['upperOp'] === '<')))
					return 'Диапазон поля «'.$field[0].'» пуст.';
				continue;
			}
			if ($value !== '' && self::compare($field[1], $value, $value) === null) return 'Проверьте значение поля «'.$field[0].'».';
		}
		return null;
	}

	/** Нормализует пользовательскую границу, сохраняя исходную версию пакета. */
	public static function bound(string $type, string $value): string
	{
		$value = trim($value);
		return $type === 'semver' ? SemVer::expandBound($value) : $value;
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
			$cmp = self::compare($field[1], $parts[$key], self::bound($field[1], $value));
			if ($condition['op'] === 'range') {
				// Обе границы проверяются на одном значении текущего пакета.
				$end = self::compare($field[1], $parts[$key], self::bound($field[1], $condition['end']));
				if ($cmp === null || $end === null || $cmp < 0 || $end > 0
					|| ($cmp === 0 && $condition['lowerOp'] === '>')
					|| ($end === 0 && $condition['upperOp'] === '<')) return false;
				continue;
			}
			if ($cmp === null || !match ($condition['op']) {
				'='=>$cmp === 0, '<'=>$cmp < 0, '<='=>$cmp <= 0, '>'=>$cmp > 0, '>='=>$cmp >= 0,
				default=>false,
			}) return false;
		}
		return true;
	}
}
