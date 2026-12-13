<?php
use app\components\gridColumns\ItemColumn;
use app\models\LicItems;
use app\models\LicKeys;

return [
	'descr'=>['class'=>ItemColumn::class],
	'itemsCount'=>[
		// Для счётчика закупок ключи не нужны.
		'preparePage'=>[LicItems::class,'cacheAllItems'],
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
		'preparePage'=>static function () {
			LicItems::cacheAllItems();
			LicKeys::cacheAllItems();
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
