<?php


namespace app\models\ui;

/**
 * Персональные настройки колонок. Старые записи содержат только ширину.
 * @package models\ui
 *
 * @property string $table
 * @property string $column
 * @property string $value
 * @property integer $user_id
 */
class UiTablesCols extends \app\models\base\ArmsModel
{
	public const WRAP_MODES=['inline','wrap','list'];
	
	private static $cache=[];
	
	/**
	 * {@inheritdoc}
	 */
	public static function tableName()
	{
		return 'ui_tables_cols';
	}
	
	/**
	 * {@inheritdoc}
	 */
	public function rules()
	{
		return [
			[['table'], 'string', 'max' => 64],
			[['column'], 'string', 'max' => 32],
			[['user_id'],'integer'],
			[['value'], 'string', 'max' => 255],
		];
	}
	
	/** Ключ настроек одной таблицы конкретного пользователя. */
	private static function cacheIndex($table,$user_id) {
		return $user_id.':'.$table;
	}
	
	/** За один проход разбираем настройки и определяем, нужна ли раскладка с заданными ширинами. */
	public static function cacheTableData($table,$user_id) {
		$index=static::cacheIndex($table,$user_id);
		if (isset(static::$cache[$index])) return;
		
		$settings=['columns'=>[],'hasWidths'=>false];
		$data=static::find()->where([
			'table'=>$table,
			'user_id'=>$user_id
		])->select(['column','value'])->asArray()->all();
		
		foreach ($data as $col) {
			$column=self::settings($col['value']);
			$settings['columns'][$col['column']]=$column;
			if (isset($column['width'])) $settings['hasWidths']=true;
		}
		static::$cache[$index]=$settings;
	}
	
	/** Длинный путь вложенного атрибута может не поместиться в существующее поле varchar(32). */
	private static function columnKey(string $column): string
	{
		return mb_strlen($column)<=32 ? $column : '#'.substr(hash('sha256',$column),0,31);
	}

	/** Старые настройки содержат только число, новые могут содержать ширину и/или режим. */
	private static function settings($value): array
	{
		if (is_numeric($value)) return ['width'=>(string)$value];
		$data=json_decode((string)$value,true);
		$result=[];
		if (is_numeric($data['width']??null)) $result['width']=(string)$data['width'];
		if (in_array($data['wrapMode']??null,self::WRAP_MODES,true)) $result['wrapMode']=$data['wrapMode'];
		return $result;
	}

	/** Возвращает настройки одной колонки из общего кэша таблицы. */
	private static function columnSettings($table,$column,$user_id): array
	{
		$user_id ??= \Yii::$app->user->id;
		static::cacheTableData($table,$user_id);
		return self::$cache[self::cacheIndex($table,$user_id)]['columns'][self::columnKey($column)]??[];
	}

	/** Ширина в процентах. */
	public static function fetchColWidth($table,$column,$user_id=null)
	{
		return self::columnSettings($table,$column,$user_id)['width']??null;
	}

	/** Возвращает только персональное переопределение режима. */
	public static function fetchWrapMode($table,$column,$user_id=null): ?string
	{
		return self::columnSettings($table,$column,$user_id)['wrapMode']??null;
	}

	/** Настройка одного переноса не должна включать фиксированные ширины остальных колонок. */
	public static function colWidthsExist($table,$user_id=null): bool
	{
		$user_id ??= \Yii::$app->user->id;
		static::cacheTableData($table,$user_id);
		return self::$cache[self::cacheIndex($table,$user_id)]['hasWidths'];
	}

	/** Меняет только переданное свойство. Пустой режим возвращает колонке наследование. */
	public static function saveSetting(string $table, string $column, int $userId, string $field, string $value): bool
	{
		if (!$userId || $table==='' || $column==='') return false;
		if ($field==='width') {
			if (!is_numeric($value) || (float)$value<0 || !is_finite((float)$value)) return false;
		} elseif ($field!=='wrapMode' || ($value!=='' && !in_array($value,self::WRAP_MODES,true))) {
			return false;
		}

		$key=['table'=>$table,'column'=>self::columnKey($column),'user_id'=>$userId];
		$model=self::findOne($key);
		$data=self::settings($model->value??null);
		if ($value==='') unset($data[$field]);
		else $data[$field]=$value;

		if (!$data) {
			if ($model && $model->delete()===false) return false;
		} else {
			$model ??= new self($key);
			// Для одной ширины сохраняем совместимый числовой формат.
			$model->value=isset($data['wrapMode']) ? json_encode($data,JSON_THROW_ON_ERROR) : $data['width'];
			if (!$model->save()) return false;
		}
		unset(self::$cache[self::cacheIndex($table,$userId)]);
		return true;
	}
}
