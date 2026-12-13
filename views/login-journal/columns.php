<?php

use app\models\LoginJournal;
use app\models\LoginJournalSearch;

/** @var yii\web\View $this */
return [
	'id',
	'АРМ'=>['value'=>fn(LoginJournal $entry)=>$entry->comp?->arm?->renderItem($this)],
	'comps_id',
	'comp_name',
	'calc_time',
	'time',
	'created_at',
	'local_time'=>[
		'value'=>static fn(LoginJournal $entry)=>$entry->local_time ? gmdate('Y-m-d H:i:s',$entry->local_time) : null,
	],
	'type'=>[
		'filter'=>LoginJournal::$types,
		'value'=>static fn(LoginJournal $entry)=>LoginJournal::$types[$entry->type]??'Unknown',
	],
	'end_time',
	'end_type'=>[
		// Открытая сессия ещё не имеет типа выхода. Кнопку закрытия показывает только status.php.
		'filter'=>[LoginJournalSearch::FILTER_OPEN=>'(открыта)']+LoginJournal::$endTypes,
		'value'=>fn(LoginJournal $entry)=>$entry->isOpen
			? $this->render('/login-journal/status',['model'=>$entry])
			: $entry->endTypeName,
	],
	'flags'=>['value'=>static fn(LoginJournal $entry)=>implode(', ',$entry->flagsDescr)],
	'user_login',
	'users_id',
];
