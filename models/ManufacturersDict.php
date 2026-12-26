<?php

namespace app\models;

use app\models\base\ArmsModel;
use Yii;

/**
 * This is the model class for table "manufacturers_dict".
 *
 * @property int $id
 * @property string $word Вариант написания
 * @property int $manufacturers_id Производитель
 *
 * @property Manufacturers $manufacturers
 */
class ManufacturersDict extends ArmsModel
{
	public static $title='Синоним производителя';
	public static $titles='Синонимы производителей';
	public static $indexTitle='Словарь производителей';
	public static $addButtonText='Добавить вариант написания производителя';
	public static $useProviderPageSize=true;

	public static function modelDescription(): string
	{
		return 'Словарь вариантов написания производителей: сопоставляет строки из '
			.'отпечатков ПО/железа с каноническим производителем.';
	}

	static private $cache=[];
	static private $cacheComplete=false;

	/** Сброс после изменения словаря и после отката транзакции импорта. */
	public static function resetCache(): void
	{
		static::$cache = [];
		static::$cacheComplete = false;
	}
	
	/** @inheritdoc */
	static protected $syncableFields=[
		'word',
		'updated_at',
		'updated_by',
	];
	
	/** @inheritdoc */
	static public $syncKey='word';

    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return 'manufacturers_dict';
    }
	
	public $linksSchema=[
		'manufacturers_id' => [Manufacturers::class,'manufacturers_dicts_ids'],
	];

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['word', 'manufacturers_id'], 'required'],
            [['manufacturers_id'], 'integer'],
            [['word'], 'string', 'max' => 255],
            [['word'], 'unique'],
            [['manufacturers_id'], 'exist', 'skipOnError' => true, 'targetClass' => Manufacturers::className(), 'targetAttribute' => ['manufacturers_id' => 'id']],
        ];
    }

	/**
	 * {@inheritdoc}
	 */
	public function attributeData()
	{
		return array_merge(parent::attributeData(), [
			'word' => [
				'Вариант написания','hint'=>'Строка-вариант написания производителя, встречающаяся в отпечатках ПО/железа',
				'searchHint'=>'Введите часть варианта написания. Несколько вариантов разделите знаком |.',
			],
			'manufacturers_id' => [
				'Производитель',
				'hint'=>'Канонический производитель, которому соответствует этот вариант написания',
				'join'=>'manufacturers',
			],
		]);
	}

    /**
     * @inheritdoc
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'word' => 'Вариант написания',
            'manufacturers_id' => 'Производитель',
        ];
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getManufacturers()
    {
        return $this->hasOne(Manufacturers::className(), ['id' => 'manufacturers_id']);
    }
	
	public function getName()
	{
		return $this->word;
	}

    public function beforeSave($insert) {
        //нам все слова нужны в нижнем регистре чтобы искать регистронезависимо
        $this->word = mb_strtolower($this->word??'');
        return parent::beforeSave($insert);
    }

    /**
     * Возвращает ID производителя по написанию или NULL если не найдет
     * @param string $word написание производителя
     * @return integer ID
     * @throws \Exception
     * @throws \Throwable
     */
    public static function fetchManufacturer($word){
    	$word=mb_strtolower($word??'','utf-8');

    	if (!array_key_exists($word,static::$cache)) {
    		if (!static::$cacheComplete) {
    			//если кэш не загружался полностью ищем слово
				$item=static::find()->where(['word' => $word])->one();
				/**
				 * @var $item ManufacturersDict
				 */
				static::$cache[$word]=is_object($item)?$item->manufacturers_id:null;
			} else static::$cache[$word]=null;
	    }

        return static::$cache[$word];

    }
    
	/** При первом разборе отпечатка читаем только пары «написание → ID производителя». */
	public static function initCache(): void
	{
		if (static::$cacheComplete) return;
		// Нормализуем ключ так же, как при поиске, в том числе для старых записей словаря.
		static::$cache=static::find()->select(['manufacturers_id','word'])
			->indexBy(static fn($row)=>mb_strtolower($row['word'],'utf-8'))
			->column()+static::$cache;
		static::$cacheComplete=true;
	}

}
