<?php

use app\components\gridColumns\ItemColumn;
use app\models\OrgPhones;

return OrgPhones::withGridRelations([
	// Номер открывает услугу и сохраняет действия редактирования в модальном окне.
	'fullNum'=>['class'=>ItemColumn::class,'options'=>['static_view'=>false]],
	'comment',
	'places_id'=>['contentOptions'=>['message_on_empty'=>'- отсутствует -']],
	'services_id'=>['contentOptions'=>['item_options'=>['static_view'=>false],'message_on_empty'=>'- отсутствует -']],
	'account',
	'cost',
	'charge',
]);
