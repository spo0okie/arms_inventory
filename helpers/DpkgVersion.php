<?php

namespace app\helpers;

/** Порядок версий deb-пакетов по Debian Policy §5.6.12, без запуска внешних процессов. */
final class DpkgVersion
{
	/** Сравнивает эпоху, версию upstream и ревизию. Некорректную версию возвращает как null. */
	public static function compare(string $left, string $right): ?int
	{
		$versions = [];
		foreach ([$left, $right] as $version) {
			if (!preg_match('/\A(?:(\d+):)?([0-9][A-Za-z0-9.+:~\-]*)\z/D', $version, $parts)) return null;
			if ($parts[1] === '' && str_contains($parts[2], ':')) return null;
			$separator = strrpos($parts[2], '-');
			$revision = $separator === false ? '0' : substr($parts[2], $separator + 1);
			if (!preg_match('/\A[A-Za-z0-9.+~]+\z/D', $revision)) return null;
			$versions[] = [$parts[1] ?: '0', $separator === false ? $parts[2] : substr($parts[2], 0, $separator), $revision];
		}
		foreach ($versions[0] as $i=>$part) {
			$order = self::comparePart($part, $versions[1][$i]);
			if ($order !== 0) return $order;
		}
		return 0;
	}

	/** Тильда предшествует концу строки, буквы предшествуют остальным знакам. */
	private static function weight(string $char): int
	{
		if ($char === '~') return -1;
		if ($char === '' || ctype_digit($char)) return 0;
		return ord($char) + (ctype_alpha($char) ? 0 : 256);
	}

	/** Чередует сравнение нечисловых фрагментов и целых чисел произвольной длины. */
	private static function comparePart(string $left, string $right): int
	{
		$i = $j = 0;
		while (isset($left[$i]) || isset($right[$j])) {
			while ((isset($left[$i]) && !ctype_digit($left[$i])) || (isset($right[$j]) && !ctype_digit($right[$j]))) {
				$order = self::weight($left[$i] ?? '') <=> self::weight($right[$j] ?? '');
				if ($order) return $order;
				$i++;
				$j++;
			}
			$a = strspn($left, '0123456789', $i);
			$b = strspn($right, '0123456789', $j);
			$x = ltrim(substr($left, $i, $a), '0');
			$y = ltrim(substr($right, $j, $b), '0');
			$order = (strlen($x) <=> strlen($y)) ?: strcmp($x, $y);
			if ($order) return $order;
			$i += $a;
			$j += $b;
		}
		return 0;
	}
}
