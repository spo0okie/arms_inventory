<?php

namespace app\models;

/** Журнал изменений правила тегирования ПО. */
class SoftVersionTagRuleHistory extends HistoryModel
{
	public static $title = 'Изменение правила тегирования ПО';
	public static $titles = 'Изменения правила тегирования ПО';
	public $masterClass = SoftVersionTagRule::class;

	/** Показывает условия и формат по снимку правила на момент изменения. */
	public function attributeData()
	{
		$data = parent::attributeData();
		foreach (['format','conditions'] as $field) {
			$data[$field]['typeClass'] = \app\types\TagValueType::class;
		}
		return $data;
	}

	/** Возвращает таблицу снимков правила тегирования ПО. */
	public static function tableName()
	{
		return 'soft_version_tag_rules_history';
	}
}
