<?php

namespace tests\unit\helpers;

use app\helpers\StringHelper;
use app\helpers\SoftwareVersionFilter;
use app\helpers\DpkgVersion;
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

	/** Проверяет порядок числовых частей и использование этого порядка обоими форматами. */
	public function testVersionComparison()
	{
		$this->assertLessThan(0, StringHelper::compareVersions('1.8.0-3', '1.18.0-3'));
		$this->assertGreaterThan(0, StringHelper::compareVersions('1.18.0-10', '1.18.0-3'));
		$this->assertSame(0, StringHelper::compareVersions('1.18.0-3', '1.18.0-3'));
		$formats = require dirname(__DIR__, 3).'/config/soft-version-formats.php';
		$before = ['op'=>'<', 'value'=>'1.18.0-3'];
		$this->assertTrue(SoftwareVersionFilter::matches('1.8.0-3+deb12u1', $formats['debian-stable'], ['base'=>$before]));
		$this->assertFalse(SoftwareVersionFilter::matches('1.18.0-3+deb12u1', $formats['debian-stable'], ['base'=>$before]));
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
