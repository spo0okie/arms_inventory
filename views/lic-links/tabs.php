<?php

use app\components\TabsWidget;
use app\helpers\FieldsHelper;
use app\models\links\LicLinks;
use yii\data\ActiveDataProvider;

/** Вкладки привязок группы лицензий, закупки или ключа. */
/* @var $this yii\web\View */
/* @var $model app\models\LicGroups|app\models\LicItems|app\models\LicKeys */
/* @var $licType string Тип лицензии из LicLinks::$licTypes */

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
// Все строки относятся к уже открытой карточке. Повторно читать её для кнопки не нужно.
$linkColumns['unlink']['preparePage']=static function (array $links) use ($model) {
	foreach ($links as $link) $link->populateRelation('lic',$model);
};
$linkTabs=[];
foreach ($targets as $objType=>$target) {
	/** @var class-string<LicLinks> $linkClass */
	$linkClass='\\app\\models\\links\\'.LicLinks::linksClassName($licType,$objType);
	$catalog=$linkClass::objTableName();
	$query=$linkClass::linksQuery($model->id);
	$totals=$linkClass::linkTotals($query);
	$provider=new ActiveDataProvider([
		'id'=>'lic-'.$licType.'-'.$catalog, 'sort'=>false, 'totalCount'=>(int)$totals['rows'],
		'query'=>$query->with('object')->orderBy([$linkClass::tableName().'.id'=>SORT_ASC]),
	]);
	$linkTabs[]=TabsWidget::dynagridTab($target['id'],$target['label'].' ',$provider,[
		'header'=>$target['header'],
		'columns'=>FieldsHelper::addFieldColumns(
			$linkColumns, 'object', require __DIR__.'/../'.$catalog.'/columns.php'
		),
		'defaultOrder'=>['object.'.$target['attribute'],'comment','created_at','unlink'],
	],(int)$totals['objects']);
}
return $linkTabs;
