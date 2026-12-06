<?php

// Простые форматы сравнивают полную версию, подробные выделяют поля пакета.
return [
	'semver'=>[
		'label'=>'SemVer (простой)', 'mode'=>'full', 'help'=>'guides/version-semver.md',
		'example'=>'19.3.6-rc.1 ниже 19.3.6. Метка +build.2 не влияет на порядок.',
		'pattern'=>'/\A(?<full>.+)\z/D',
		'fields'=>['full'=>['Полная версия пакета','semver','Сравнение по семантике SemVer','разбор-версии']],
	],

	'deb-full'=>[
		'label'=>'dpkg (простой)', 'mode'=>'full', 'help'=>'guides/version-dpkg.md',
		'example'=>'1:2.4.7-3+deb12u2+b1 эпоха:версия-ревизия+метаданные',
		'pattern'=>'/\A(?<full>.+)\z/D',
		'fields'=>['full'=>['Полная версия пакета','dpkg','Порядок: эпоха, версия, ревизия.','debian']],
	],
	'rpm'=>[
		'label'=>'RPM (простой)', 'mode'=>'full', 'help'=>'guides/version-rpm.md',
		'example'=>'1:2.0-3.el9 → эпоха 1, версия 2.0, выпуск пакета 3.el9.',
		'pattern'=>'/\A(?<full>.+)\z/D',
		'fields'=>['full'=>['Полная версия пакета','rpm','Порядок: эпоха, версия, выпуск пакета.','разбор-версии']],
	],
	'numeric'=>[
		'label'=>'Числовой (простой)', 'mode'=>'full', 'help'=>'guides/version-numeric.md',
		'example'=>'10.0.19045.9 ниже 10.0.19045.10.',
		'pattern'=>'/\A(?<full>.+)\z/D',
		'fields'=>['full'=>['Полная версия пакета','numeric','От двух до четырёх чисел через точку.','разбор-версии']],
	],
	'debian'=>[
		'label'=>'dpkg / Debian (подробный)','help'=>'guides/version-dpkg.md','section'=>'debian',
		'example'=>'1:2.4.7-3+deb12u2+b1 → база 1:2.4.7-3, выпуск 12, обновление 2, пересборка 1.',
		'pattern'=>'/\A(?<base>(?:[0-9]+:)?[0-9][A-Za-z0-9.+:~\-]*?)(?:[+~]deb(?<release>[0-9]+)u(?<update>[0-9]+))?(?:\+b(?<build>[0-9]+))?\z/D',
		'fields'=>[
			'base'=>['Базовая версия пакета','version','Сравнение по числовым частям.','база-debian'],
			'release'=>['Выпуск Debian в версии пакета','integer','Число после суффикса deb','выпуск-debian'],
			'update'=>['Обновление Debian','integer','Число после u. В +deb12u3 это 3.','обновление-debian'],
			'build'=>['Номер пересборки','integer','Число после +b. В 1.14.0-1+b2 это 2.','бинарная-пересборка'],
		],
	],
	'ubuntu'=>[
		'label'=>'dpkg / Ubuntu (подробный)','help'=>'guides/version-dpkg.md','section'=>'ubuntu',
		'example'=>'1:1.24.0-2ubuntu7.20 → база 1:1.24.0-2 и ревизия Ubuntu 7.20.',
		'pattern'=>'/\A(?<base>(?:[0-9]+:)?[0-9][a-zA-Z0-9.+:~\-]*-[0-9]+)ubuntu(?<revision>[0-9]+(?:\.[0-9]+)*)\z/D',
		'fields'=>[
			'base'=>['Базовая версия пакета','version','Основная часть версии','база-ubuntu'],
			'revision'=>['Ревизия Ubuntu','version','Часть после ubuntu','ревизия-ubuntu'],
		],
	],
];
