<?php

use app\components\gridColumns\ItemColumn;
use app\components\ListObjectsWidget;
use app\components\widgets\page\ModelWidget;
use app\models\Users;
use app\models\LoginJournal;

/* @var $this yii\web\View */

// Вкладки лицензии используют эти колонки без UsersSearch.
return Users::withGridRelations([
	'employee_id',
	// Обе формы ФИО выводит item.php сотрудника.
	'Ename'=>['class'=>ItemColumn::class],
	'shortName'=>['class'=>ItemColumn::class,'options'=>['short'=>true]],
	'Doljnost',
	'org_name'=>[
		'value'=>fn(Users $user)=>$user->org?->renderItem($this,['static_view'=>true]),
	],
	'orgStruct_name'=>[
		'value'=>static fn(Users $user)=>ModelWidget::widget(['model'=>$user->orgStruct]),
	],
	'Login',
	'Email'=>['format'=>'email'],
	'Phone'=>[
		'value'=>function(Users $user) {
			// Показываем номера с IP-телефонов, при их отсутствии — номер сотрудника.
			$items=[];
			foreach ($user->techs as $tech) {
				if ($tech->isVoipPhone && strlen($tech->comment))
					$items[]=$tech->renderItem($this,['static_view'=>true,'name'=>$tech->comment]);
			}
			return $items ? implode(' ',$items) : $user->Phone;
		},
	],
	'techs'=>[
		'wrapMode'=>'list',
		'value'=>static fn(Users $user)=>ListObjectsWidget::grid($user->techs,['static_view'=>true]),
	],
	'arms'=>[
		'wrapMode'=>'list',
		'value'=>static fn(Users $user)=>ListObjectsWidget::grid(
			array_filter($user->techs,static fn($tech)=>$tech->model->type->is_computer??false),
			['static_view'=>true]
		),
	],
	'lastThreeLogins'=>[
		'preparePage'=>[LoginJournal::class,'loadLastThreeLogins'],
		'value'=>function(Users $user) {
			$items=[];
			foreach ($user->lastThreeLogins as $logon)
				$items[]=$this->render('/login-journal/item-comp',['model'=>$logon,'suffix'=>'','static_view'=>true]);
			return implode('<br />',$items);
		},
	],
	'Mobile'=>[
		'value'=>static fn(Users $user)=>implode(', ',array_filter([$user->Mobile,$user->private_phone])),
	],
	'acls',
	'scheduledAccess',
	'netIps',
	'lics',
],['lics']);
