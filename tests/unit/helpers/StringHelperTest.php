<?php

namespace tests\unit\helpers;

use app\helpers\StringHelper;
use app\helpers\SoftwareVersionFilter;
use app\helpers\DpkgVersion;
use app\helpers\SemVer;
use Codeception\Test\Unit;

/**
 * Тесты транслитерации и сравнения версий.
 */
class StringHelperTest extends Unit
{
	/**
	 * @var \UnitTester
	 */
	protected $tester;

	/** Пограничные случаи порядка dpkg, в которых естественное сравнение строк недостаточно. */
	public function testDpkgOrder()
	{
		foreach ([
			['1.0~rc1','1.0'], ['1.0~~','1.0~'], ['1.0-1+b2','1.0-1+deb11u1'],
			['1:99.9','2:1.0'], ['1.0-9','1.0-10'], ['1.0a','1.0+'],
		] as [$older,$newer]) {
			$this->assertLessThan(0, DpkgVersion::compare($older,$newer));
			$this->assertGreaterThan(0, DpkgVersion::compare($newer,$older));
		}
		$this->assertSame(0, DpkgVersion::compare('0:1.02-0','1.2'));
		$this->assertNull(DpkgVersion::compare('1.0-', '1.0'));
	}

	/** Проверяет порядок предварительных выпусков и строгий синтаксис SemVer. */
	public function testSemVerOrder()
	{
		$sequence = ['alpha','alpha.1','alpha.beta','beta','beta.2','beta.11','rc.1'];
		$previous = '0.999999999999999999999999.0';
		foreach ($sequence as $suffix) {
			$next = '1.0.0-'.$suffix;
			$this->assertLessThan(0, SemVer::compare($previous, $next));
			$previous = $next;
		}
		$this->assertLessThan(0, SemVer::compare($previous, '1.0.0'));
		$this->assertSame(0, SemVer::compare('1.0.0+build.002', '1.0.0'));
		foreach (['01.0.0','1.0','1.0.0-01','1.0.0-a..b','1.0.0+','v1.0.0'] as $invalid)
			$this->assertNull(SemVer::compare($invalid, '1.0.0'));
	}

	/** Проверяет оба простых формата через те же условия, что отправляет редактор. */
	public function testRpmAndNumericFilters()
	{
		$formats = require dirname(__DIR__, 3).'/config/soft-version-formats.php';
		foreach ([
			'rpm'=>['2.0~rc1','2.0','2.0^git1','2.0.1','2.0.1-9.el9','2.0.1-10.el9','1:1.0-1'],
			'numeric'=>['1.2','1.2.0','1.2.0.0','1.2.0.10','1.10','10.0.19045.4046'],
		] as $key=>$versions) {
			$format = $formats[$key];
			foreach (array_slice($versions, 1) as $i=>$newer) {
				$older = $versions[$i];
				$this->assertTrue(SoftwareVersionFilter::matches($older, $format, ['full'=>['op'=>'<','value'=>$newer]]));
				$this->assertTrue(SoftwareVersionFilter::matches($newer, $format, ['full'=>['op'=>'>','value'=>$older]]));
			}
			// Закрытое начало и открытый конец проверяются в семантике текущего формата.
			$range = ['full'=>['op'=>'range','lowerOp'=>'>=','value'=>$versions[0],'upperOp'=>'<','end'=>$versions[2]]];
			$this->assertNull(SoftwareVersionFilter::error($format, $range));
			$this->assertTrue(SoftwareVersionFilter::matches($versions[0], $format, $range));
			$this->assertTrue(SoftwareVersionFilter::matches($versions[1], $format, $range));
			$this->assertFalse(SoftwareVersionFilter::matches($versions[2], $format, $range));
		}
		foreach ([
			['rpm','0:1+001a-03','1.1a-3'], ['numeric','1.002.2147483647','1.2.2147483647'],
		] as [$key,$left,$right]) {
			$this->assertTrue(SoftwareVersionFilter::matches($left, $formats[$key], ['full'=>['op'=>'=','value'=>$right]]));
		}
		foreach (['rpm'=>['x:1.0','1:','1--2','1.2-', '1.0/2'], 'numeric'=>['1','1.0rc1','1..2','1.2.3.4.5','1.2147483648']] as $key=>$invalid) {
			foreach ($invalid as $value) {
				$this->assertNotNull(SoftwareVersionFilter::error($formats[$key], ['full'=>['op'=>'=','value'=>$value]]));
				$this->assertFalse(SoftwareVersionFilter::matches($value, $formats[$key], ['full'=>['op'=>'>','value'=>'1.0']]));
			}
		}
	}

	/** Проверяет границы из бюллетеня, числовые токены и ошибочные интервалы. */
	public function testVersionRanges()
	{
		$formats = require dirname(__DIR__, 3).'/config/soft-version-formats.php';
		$range = ['op'=>'range','lowerOp'=>'>=','value'=>'19.3','upperOp'=>'<','end'=>'19.3.6'];
		$format = $formats['semver'];
		$this->assertNull(SoftwareVersionFilter::error($format, ['full'=>$range]));
		foreach (['19.2.9'=>false,'19.3'=>false,'19.3.0'=>true,'19.3.6-rc.1'=>true,'19.3.6+build.2'=>false] as $version=>$matches)
			$this->assertSame($matches, SoftwareVersionFilter::matches($version, $format, ['full'=>$range]));
		foreach ([['end'=>'19.3.0'],['end'=>'18.0.0'],['end'=>''],['end'=>[]],['end'=>'19.x'],['lowerOp'=>'=']] as $invalid)
			$this->assertNotNull(SoftwareVersionFilter::error($format, ['full'=>$invalid + $range]));
		$point = ['upperOp'=>'<=','end'=>'19.3.0+build.2'] + $range;
		$this->assertNull(SoftwareVersionFilter::error($format, ['full'=>$point]));
		$this->assertTrue(SoftwareVersionFilter::matches('19.3.0', $format, ['full'=>$point]));
		$updates = ['update'=>['value'=>'2','end'=>'5','lowerOp'=>'>','upperOp'=>'<='] + $range];
		foreach (['2.0-1'=>false,'2.0-1+deb12u2'=>false,'2.0-1+deb12u5'=>true,'2.0-1+deb12u10'=>false] as $version=>$matches)
			$this->assertSame($matches, SoftwareVersionFilter::matches($version, $formats['debian'], $updates));
		$this->assertTrue(SoftwareVersionFilter::matches('1.0~rc1', $formats['deb-full'],
			['full'=>['value'=>'0.9','end'=>'1.0'] + $range]));
	}

	/** Проверяет порядок числовых частей и использование этого порядка обоими форматами. */
	public function testVersionComparison()
	{
		$this->assertLessThan(0, StringHelper::compareVersions('1.8.0-3', '1.18.0-3'));
		$this->assertGreaterThan(0, StringHelper::compareVersions('1.18.0-10', '1.18.0-3'));
		$this->assertSame(0, StringHelper::compareVersions('1.18.0-3', '1.18.0-3'));
		$formats = require dirname(__DIR__, 3).'/config/soft-version-formats.php';
		$before = ['op'=>'<', 'value'=>'1.18.0-3'];
		$this->assertTrue(SoftwareVersionFilter::matches('1.8.0-3+deb12u1', $formats['debian'], ['base'=>$before]));
		$this->assertFalse(SoftwareVersionFilter::matches('1.18.0-3+deb12u1', $formats['debian'], ['base'=>$before]));
		$this->assertTrue(SoftwareVersionFilter::matches('1.8.0-3ubuntu7.9', $formats['ubuntu'], [
			'base'=>$before, 'revision'=>['op'=>'<', 'value'=>'7.20'],
		]));
	}

	/**
	 * Транслит в нижний регистр латиницы: многобуквенные ж/ч/ш/щ/ю/я,
	 * отбрасывание ъ/ь, латиница и не-буквы не трогаются (кроме регистра)
	 */
	public function testTranslit()
	{
		$this->assertSame('ivanov', StringHelper::translit('Иванов'));
		$this->assertSame('schukin', StringHelper::translit('Щукин'));
		$this->assertSame('yurii zhdanov', StringHelper::translit('Юрий Жданов'), 'й -> i');
		$this->assertSame('podyachii', StringHelper::translit('Подъячий'), 'ъ отбрасывается');
		$this->assertSame('igor', StringHelper::translit('Игорь'), 'ь отбрасывается');
		//латиница/цифры/знаки сохраняются, лишь приводится регистр
		$this->assertSame('abc-123.x', StringHelper::translit('Abc-123.X'));
		$this->assertSame('', StringHelper::translit(''));
	}
}
