<?php

use app\components\DynaGridWidget;
use app\helpers\FieldsHelper;
use app\models\links\LicLinks;
use yii\data\ArrayDataProvider;

/** Вкладки привязок группы лицензий, закупки или ключа. */
/* @var $this yii\web\View */
/* @var $model app\models\LicGroups|app\models\LicItems|app\models\LicKeys */
/* @var $licType string Тип лицензии из LicLinks::$licTypes */
/* @var $badge string Начало счётчика в заголовке вкладки карточки */

// Идентификаторы вкладок и таблиц уже используются в cookie и персональных раскладках.
$targets=[
	'users'=>[
		'id'=>'users', 'attribute'=>'shortName',
		'label'=>'Привязки к пользователям',
		'header'=>'Распределение лицензий по пользователям',
	],
	'comps'=>[
		'id'=>'computers', 'attribute'=>'name',
		'label'=>'Привязки к ОС / ВМ',
		'header'=>'Распределение лицензий по операционным системам / виртуальным машинам',
	],
	'arms'=>[
		'id'=>'techs', 'attribute'=>'num',
		'label'=>'Привязки к АРМ',
		'header'=>'Распределение лицензий по рабочим местам',
	],
];

$linkColumns=require __DIR__.'/columns.php';
$linkTabs=[];
foreach ($targets as $objType=>$target) {
	/** @var class-string<LicLinks> $linkClass */
	$linkClass='\\app\\models\\links\\'.LicLinks::linksClassName($licType,$objType);
	$catalog=$linkClass::objTableName();
	$links=$linkClass::findLinks($model->id);

	// Счётчик, как и связь hasMany, учитывает каждый существующий объект один раз на всех страницах.
	$objectIds=[];
	foreach ($links as $link) {
		if ($link->object) $objectIds[$link->object->id]=true;
	}
	$linkTabs[]=[
		'id'=>$target['id'],
		'label'=>$target['label'].' '.$badge.count($objectIds).'</span>',
		'content'=>DynaGridWidget::widget([
			'id'=>'lic-'.$licType.'-'.$catalog,
			'header'=>$target['header'],
			'columns'=>FieldsHelper::addFieldColumns(
				$linkColumns, 'object', require __DIR__.'/../'.$catalog.'/columns.php'
			),
			'defaultOrder'=>['object.'.$target['attribute'],'comment','created_at','unlink'],
			// Редактор комментария адресует запись привязки по её собственному ID.
			'dataProvider'=>new ArrayDataProvider(['allModels'=>$links,'key'=>'id']),
			'model'=>new $linkClass(),
		]),
	];
}
return $linkTabs;
