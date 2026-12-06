<?php

namespace app\helpers;

/** Сравнивает полные RPM-версии [epoch:]version[-release] по правилам rpm-version(7). */
final class RpmVersion
{
	/** Возвращает знак сравнения EVR или null при ошибке формата. */
	public static function compare(string $left, string $right): ?int
	{
		$pattern = '/\A(?:(?<epoch>[0-9]+):)?(?<version>[A-Za-z0-9.+_~^]+)(?:-(?<release>[A-Za-z0-9.+_~^]+))?\z/';
		if (!preg_match($pattern, $left, $a) || !preg_match($pattern, $right, $b)) return null;
		$order = self::compareNumber($a['epoch'], $b['epoch']) ?: self::comparePart($a['version'], $b['version']);
		if ($order !== 0) return $order;
		if (!isset($a['release'], $b['release'])) return isset($a['release']) <=> isset($b['release']);
		return self::comparePart($a['release'], $b['release']);
	}

	/** Сравнивает цифры без ограничения длины. Пропущенная эпоха равна нулю. */
	private static function compareNumber(string $a, string $b): int
	{
		$a = ltrim($a, '0');
		$b = ltrim($b, '0');
		return (strlen($a) <=> strlen($b)) ?: strcmp($a, $b);
	}

	/** Сравнивает сегменты version или release, пропуская разделители. */
	private static function comparePart(string $left, string $right): int
	{
		$segments = '/[0-9]+|[A-Za-z]+|[~^]/';
		preg_match_all($segments, $left, $a);
		preg_match_all($segments, $right, $b);
		$count = max(count($a[0]), count($b[0]));
		for ($i = 0; $i < $count; $i++) {
			$x = $a[0][$i] ?? '';
			$y = $b[0][$i] ?? '';
			if ($x === $y) continue;
			$order = self::rank($x) <=> self::rank($y);
			if ($order === 0) $order = ctype_digit($x) ? self::compareNumber($x, $y) : strcmp($x, $y);
			if ($order !== 0) return $order;
		}
		return 0;
	}

	/** Тильда предшествует концу версии, снимок с ^ следует за ним. */
	private static function rank(string $segment): int
	{
		return match ($segment) {
			'~'=>0, ''=>1, '^'=>2, default=>ctype_digit($segment) ? 4 : 3,
		};
	}
}
