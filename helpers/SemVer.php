<?php

namespace app\helpers;

/** Сравнивает версии по приоритету SemVer 2.0, включая предварительные выпуски. */
final class SemVer
{
	/** В границе из бюллетеня разрешаем опустить нулевой патч. */
	public static function expandBound(string $value): string
	{
		return preg_match('/\A(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\z/', $value) ? $value.'.0' : $value;
	}

	/** Возвращает компоненты порядка. Метаданные сборки проверяются только на синтаксис. */
	private static function parse(string $value): ?array
	{
		$number = '(0|[1-9][0-9]*)';
		$ids = '[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*';
		if (!preg_match("/\A$number\.$number\.$number(?:-($ids))?(?:\+$ids)?\z/", $value, $parts)) return null;
		$pre = isset($parts[4]) ? explode('.', $parts[4]) : [];
		foreach ($pre as $id) {
			if (ctype_digit($id) && strlen($id) > 1 && $id[0] === '0') return null;
		}
		return [[$parts[1], $parts[2], $parts[3]], $pre];
	}

	/** Сравнивает идентификаторы без преобразования длинных номеров в PHP int. */
	private static function compareId(string $a, string $b): int
	{
		$numA = ctype_digit($a);
		$numB = ctype_digit($b);
		if ($numA !== $numB) return $numA ? -1 : 1;
		if ($numA && strlen($a) !== strlen($b)) return strlen($a) <=> strlen($b);
		return strcmp($a, $b);
	}

	/** Возвращает знак сравнения или null при нарушении синтаксиса любой версии. */
	public static function compare(string $left, string $right): ?int
	{
		$a = self::parse($left);
		$b = self::parse($right);
		if ($a === null || $b === null) return null;
		foreach ($a[0] as $i=>$part) {
			if ($order = self::compareId($part, $b[0][$i])) return $order;
		}
		// Релиз старше каждого предварительного выпуска с той же тройкой чисел.
		if (!$a[1] || !$b[1]) return empty($a[1]) <=> empty($b[1]);
		foreach ($a[1] as $i=>$part) {
			if (!isset($b[1][$i])) return 1;
			if ($order = self::compareId($part, $b[1][$i])) return $order;
		}
		return count($a[1]) <=> count($b[1]);
	}
}
