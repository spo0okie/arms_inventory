<?php

namespace app\models;

/** Журнал изменений тега. */
class TagsHistory extends HistoryModel
{
	public static $title = 'Изменение тега';
	public static $titles = 'Изменения тега';
	public $masterClass = Tags::class;

	/** Цвет надписи при выводе исторического тега в журнале правила. */
	public function getTextColor()
	{
		return \app\helpers\ColorHelper::contrastColor($this->color);
	}

	/** Возвращает таблицу снимков тега. */
	public static function tableName()
	{
		return 'tags_history';
	}
}
