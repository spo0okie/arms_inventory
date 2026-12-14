<?php
use app\components\gridColumns\ItemColumn;
use app\models\LicGroups;
use app\models\LicItems;

return [
	'descr'=>['class'=>ItemColumn::class],
	'itemsCount'=>[
		// Для счётчика закупок ключи не нужны.
		'preparePage'=>static fn(array $groups)=>LicGroups::loadRelatedModels($groups,'licItems'),
		'header'=>'Закупок<br/>акт/всего',
		'headerOptions'=>['qtip_ttip'=>'Активных (не истёкших) закупок / всего закупок этого типа лицензий'],
		'value'=>static function($item) {
			return $item->activeItemsCount.'/'.count($item->licItemsCached);
		},
		'contentOptions'=>static function($item){
			return [
				'class'=>count($item->licItemsCached)?($item->activeItemsCount?'table-success':'table-danger'):'alert-gray-striped'
			];
		},
	],
	'keysCount'=>[
		// Эту колонку можно оставить видимой без счётчика закупок.
		'preparePage'=>static function (array $groups) {
			// Повторная подготовка связи не перечитывает уже загруженные закупки.
			$items=LicGroups::loadRelatedModels($groups,'licItems');
			LicItems::loadKeyUsage(array_filter($items,static fn(LicItems $item)=>$item->active));
		},
		'header'=>'Лицензий<br/>исп/всего',
		'headerOptions'=>['qtip_ttip'=>'Распределённых (используемых) лицензий / всего активных лицензий этого типа'],
		'value'=>static function($item) {
			return $item->usedCount.'/'.$item->activeCount;
		},
		'contentOptions'=>static function($item){
			return [
				'class'=>$item->usedCount==$item->activeCount?
					($item->activeCount?'table-success':'alert-gray-striped'):
					($item->usedCount>$item->activeCount?'table-danger':'table-info')
			];
		},
	],
	'comment',
];
