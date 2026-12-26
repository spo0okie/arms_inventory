<?php

namespace app\models;

use app\helpers\ArrayHelper;
use app\models\base\ArmsModel;

/**
 * This is the model class for table "comps_rescan_queue".
 *
 * @property int $id
 * @property int $comps_id
 * @property int|null $soft_id null = полный рескан (изменился отпечаток/паспорт ОС)
 * @property string|null $updated_at
 * @property string|null $updated_by
 * @property string sname
 */
class CompsRescanQueue extends ArmsModel
{

	/**
	 * Повторная постановка получает новый id даже в ту же секунду.
	 * Сначала сохраняем замену, затем убираем только видимые до неё дубли.
	 */
	public static function enqueue(array $ids, ?int $softId=null): void
	{
		if (!$ids) return;
		$pending = static::find()->select('id')
			->where(['comps_id'=>$ids, 'soft_id'=>$softId])->column();
		foreach (array_unique($ids) as $id) {
			$job = new static(['soft_id'=>$softId, 'comps_id'=>$id]);
			if (!$job->save()) throw new \RuntimeException('Не удалось запланировать рескан ОС '.$id);
		}
		if ($pending) static::deleteAll(['id'=>$pending]);
	}

	/** Снимок заданий до загрузки ОС и кэшей справочника для всей порции. */
	public static function batch(int $count): array
	{
		$hosts = static::find()->select('comps_id')->groupBy('comps_id')
			->orderBy('MIN(id) ASC')->limit($count)->column();
		$batch = [];
		foreach (static::find()->select(['id','comps_id'])->where(['comps_id'=>$hosts])
			->orderBy('id')->asArray()->all() as $row) {
			$batch[$row['comps_id']][] = $row['id'];
		}
		return $batch;
	}

	/** Ошибка одной ОС не должна блокировать следующие порции даже при count=1. */
	public static function retryLater(array $ids): void
	{
		static::getDb()->transaction(static function ($db) use ($ids) {
			$rows = static::find()->select(['comps_id','soft_id','updated_at','updated_by'])
				->where(['id'=>$ids])->asArray()->all();
			if (!$rows) return;
			// Если постановщик уже заменил задание, не восстанавливаем старую копию.
			if (static::deleteAll(['id'=>$ids]) !== count($rows)) {
				throw new \RuntimeException('Очередь изменилась во время переноса задания');
			}
			$db->createCommand()->batchInsert(static::tableName(), array_keys($rows[0]), $rows)->execute();
		});
	}

	public static $title='Запланированный рескан';
	public static $titles='Запланированные ресканы';

	public static function modelDescription(): string
	{
		return 'Служебная очередь повторного распознавания ПО: задания на повторный '
			.'разбор отпечатка софта ОС (например после правки выражений продукта).';
	}

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'comps_rescan_queue';
    }
	
	public $linksSchema=[
		'comps_id' =>			Comps::class,
		'soft_id' =>			Soft::class,
	];
	
	/**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['updated_at', 'updated_by', 'soft_id'], 'default', 'value' => null],
            [['comps_id'], 'required'],
            [['comps_id', 'soft_id'], 'integer'],
            [['updated_at'], 'safe'],
            [['updated_by'], 'string', 'max' => 32],
		];
    }

    /**
     * {@inheritdoc}
     */
	public function attributeData()
	{
		return ArrayHelper::recursiveOverride(parent::attributeData(),[
			'comps_id' => [
				'OS/VM',
				'hint' => 'Операционная система, для которой запланирован повторный разбор отпечатка',
				'indexHint' => 'Операционная система для сканирования',
			],
			'soft_id' => [
				'ПО',
				'hint' => 'Программный продукт, из-за которого запланирован рескан. '
					.'Пусто — полный рескан из-за изменения отпечатка софта/паспорта самой ОС',
				'indexHint' => 'Программное обеспечение, которое инициировало повторное сканирование',
			],
			'updated_by' => [
				'Обновил',
				'hint' => 'Кто создал задание (заполняется автоматически)',
			],
        ]);
    }
	
	/**
	 * Возвращает закрепленное на компе ПО
	 */
	public function getSoft()
	{
		return $this->hasOne(Soft::class, ['id' => 'soft_id']);
	}

}