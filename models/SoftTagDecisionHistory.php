<?php

namespace app\models;

/** Журнал изменений решения по установке ПО. */
class SoftTagDecisionHistory extends HistoryModel
{
	public static $title = 'Изменение решения по установке ПО';
	public static $titles = 'Изменения решения по установке ПО';
	public $masterClass = SoftTagDecision::class;

	/** Возвращает таблицу снимков решения по установке ПО. */
	public static function tableName()
	{
		return 'soft_tag_decisions_history';
	}
}
