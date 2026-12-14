<?php

use app\components\gridColumns\DefaultColumn;
use app\models\LicItems;

return LicItems::withGridRelations([
	// Тип лицензии уже виден в соседней колонке или заголовке карточки.
	'descr'=>[
		'value'=>fn(LicItems $item)=>$item->renderItem($this,['name'=>$item->descr]),
	],
	'lic_group_id'=>['class'=>DefaultColumn::class],
	'comment'=>['class'=>DefaultColumn::class],
	// Число использований в статусе учитывает ключи только для видимой колонки.
	'status'=>['preparePage'=>[LicItems::class,'loadKeyUsage']],
],['lic_group_id']);
