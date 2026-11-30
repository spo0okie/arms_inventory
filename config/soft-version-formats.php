<?php

// Форматы описывают строку версии. Имена групп совпадают с ключами полей.
return [
	'deb-full'=>[
		'label'=>'Debian / Ubuntu (dpkg)', 'mode'=>'full',
		'pattern'=>'/\A(?<full>.+)\z/D',
		'fields'=>['full'=>['Полная версия пакета','dpkg','Версия целиком, включая эпоху и суффиксы. Сравнение по правилам dpkg.']],
	],
	'version-full'=>[
		'label'=>'Версия с числовыми частями', 'mode'=>'full',
		'pattern'=>'/\A(?<full>.+)\z/D',
		'fields'=>['full'=>['Полная версия пакета','version','Числовые части сравниваются по величине: 1.8 ниже 1.18.']],
	],
	'debian'=>[
		'label'=>'Debian (части версии)',
		'pattern'=>'/\A(?<base>(?:[0-9]+:)?[0-9][A-Za-z0-9.+:~\-]*?)(?:[+~]deb(?<release>[0-9]+)u(?<update>[0-9]+))?(?:\+b(?<build>[0-9]+))?\z/D',
		'fields'=>[
			'base'=>['Базовая версия пакета','version','Часть перед обновлением Debian и бинарной пересборкой.'],
			'release'=>['Выпуск Debian в версии пакета','integer','Число после deb в +deb12u1 или ~deb12u1.'],
			'update'=>['Обновление Debian','integer','Число после u в +deb12u1.'],
			'build'=>['Номер пересборки','integer','Число после +b. В 1.14.0-1+b2 это 2.'],
		],
	],
	'debian-stable'=>[
		'label'=>'Debian stable update (+debNuM)',
		'pattern'=>'/\A(?<base>(?<upstream>(?:[0-9]+:)?[0-9][a-zA-Z0-9.+:~\-]*)-(?<revision>[0-9a-zA-Z.+~]+))\+deb(?<release>[0-9]+)u(?<update>[0-9]+)\z/D',
		'fields'=>[
			'base'=>['Базовая версия пакета','version','Часть перед суффиксом +debNuM.'],
			'release'=>['Выпуск Debian в версии пакета','integer','Число после deb. В +deb12u1 это 12.'],
			'update'=>['Обновление Debian','integer','Число после u. В +deb12u1 это 1.'],
		],
	],
	'ubuntu'=>[
		'label'=>'Ubuntu (NubuntuM)',
		'pattern'=>'/\A(?<base>(?:[0-9]+:)?[0-9][a-zA-Z0-9.+:~\-]*-[0-9]+)ubuntu(?<revision>[0-9]+(?:\.[0-9]+)*)\z/D',
		'fields'=>[
			'base'=>['Базовая версия пакета','version','Часть версии перед ubuntu.'],
			'revision'=>['Ревизия Ubuntu','version','Числа после ubuntu. В 1.24.0-2ubuntu7.20 это 7.20.'],
		],
	],
];
