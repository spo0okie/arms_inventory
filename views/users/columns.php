<?php

use app\components\ListObjectsWidget;
use yii\helpers\Html;
use kartik\grid\GridView;

use app\components\widgets\page\ModelWidget;
/* @var $this yii\web\View */
/* @var $searchModel app\models\UsersSearch */
/* @var $dataProvider yii\data\ActiveDataProvider */

$renderer=$this;
return [
	'employee_id',
	'Ename'		=>[	'value' => function($data) use($renderer) {return ModelWidget::widget(['model'=>$data]);}	],
	'shortName'	=>[	'value' => function($data) use($renderer) {return ModelWidget::widget(['model'=>$data,'options'=>['short'=>true]]);}],
	'Doljnost',
	'org_name'=>[
		'value' => function($data) use($renderer){
			if (!is_object($data->org)) return null;
			return ModelWidget::widget(['model'=>$data->org,'options'=>['static_view'=>true]]);
		}
	],
	'orgStruct_name'=>[
		'value' => function($data) use($renderer){return ModelWidget::widget(['model'=>$data->orgStruct]);}
	],
	'Login',
	'Email'=>['format'=>'email'],
	'Phone'=>[
		'value' => function($data) use($renderer){
			$techs=$data->techs;
			if (!is_array($techs) || count($techs)==0) {
				return $data->Phone;
			} else {
				$items=[];
				foreach ($techs as $tech)
					if ($tech->isVoipPhone && strlen($tech->comment))
						$items[]=ModelWidget::widget(['model'=>$tech,'options'=>['static_view'=>true,'name'=>$tech->comment]]);
				return count($items)?implode(' ',$items):$data->Phone;
			}
		}
	],
	'techs'=>[
		'value' => static function($data){
			return $data->techs ? ListObjectsWidget::inline($data->techs,['static_view'=>true],'<br />') : null;
		}
	],
	'arms'=>[
		'value' => static function($data){
			$arms=array_filter($data->techs,static fn($tech)=>$tech->model->type->is_computer??false);
			return $arms ? ListObjectsWidget::inline($arms,['static_view'=>true],'<br />') : null;
		}
	],
	//где сотрудник работает сейчас и работал недавно — то же, что блок «Входы на ПК» в карточке.
	//Колонка по умолчанию скрыта: это запрос на каждую строку
	'lastThreeLogins'=>[
		'value' => function($data) use($renderer){
			$items=[];
			foreach ($data->lastThreeLogins as $logon)
				$items[]=$renderer->render('/login-journal/item-comp',['model'=>$logon,'suffix'=>'','static_view'=>true]);
			return implode('<br />',$items);
		}
	],
	'Mobile'=>[
		'value' => function($data) {
			$tokens = [];
			if ($data->Mobile) $tokens[] = $data->Mobile;
			if ($data->private_phone) $tokens[] = $data->private_phone;
			return implode(", ",$tokens);
		}
	],
	'acls',
	'scheduledAccess',
	'netIps',
	'lics',
];


