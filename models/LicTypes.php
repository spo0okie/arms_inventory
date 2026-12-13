<?php

namespace app\models;

use app\models\base\ArmsModel;
use Yii;
use yii\db\ActiveQuery;

/**
 * This is the model class for table "lic_types".
 *
 * @property int $id Идентификатор
 * @property string $name Служебное имя
 * @property string $descr Описание
 * @property string $comment Комментарий
 * @property string $links Ссылки
 * @property string $created_at Время создания
 * @property string $created_by Автор создания
 *
 * @property LicGroups[] $licGroups Группы лицензий по этой схеме
 */
class LicTypes extends ArmsModel
{

	public static $title='Схема лицензирования';
	public static $titles='Схемы лицензирования';
	/** Под этим ID сохранены персональные настройки списка схем лицензирования. */
	public static $indexGridId='lic-types';

	public static function modelDescription(): string
	{
		return 'Схемы лицензирования: как считается лицензия (на ПК, плавающая, на сокет и т.п.); переиспользуются в типах лицензий.';
	}

    /**
     * @inheritdoc
     */
    public static function tableName()
    {return 'lic_types';}

    public static $syncableFields=['name','descr','comment','links','updated_at','updated_by'];

	public $linksSchema=[
		'scans_id'=>Scans::class,
		// Группы лицензий блокируют удаление используемой схемы.
		'lic_groups_ids'=>[LicGroups::class,'lic_types_id'],
	];

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['descr', 'comment'], 'required'],
            [['created_at','created_by','links'], 'safe'],
            [['name'], 'string', 'max' => 32],
            [['descr'], 'string', 'max' => 128],
            [['name'], 'unique'],
        ];
    }

	/**
	 * @inheritdoc
	 */
	public function attributeData()
	{
		return [
			'comment' => [
				'Описание',
				'hint' => 'Подробное описание схемы лицензирования. Если описание сложное, удобно добавить в поле «Ссылки» ссылку на официальную документацию или свою статью',
				'type' => 'text',
				'typeClass' => \app\types\TextType::class,
			],
			'created_at' => [
				'Время создания',
				'hint' => 'Дата/время создания объекта в БД',
				'readOnly' => true,
				'typeClass' => \app\types\DatetimeType::class,
			],
			'created_by' => [
				'Автор',
				'hint' => 'Учетная запись, создавшая объект в БД',
				'readOnly' => true,
				'typeClass' => \app\types\StringType::class,
			],
			'descr' => [
				'Название',
				'hint' => 'Понятное для человека название схемы',
			],
			'links' => [
				'Ссылки',
				//формат заполнения подскажет UrlsType (inputHint)
				'hint' => 'Желательно указать ссылку на описание схемы лицензирования в интернете',
				'typeClass' => \app\types\UrlsType::class,
			],
			'name' => [
				'Служебное имя',
				'hint' => 'Машинное название схемы латиницей, в нижнем регистре и без пробелов. Зарезервировано, пока нигде не используется',
			],
			//search-параметры контроллера (join-фильтры, не атрибуты модели)
			'product_id' => ['ID продукта (ПО)', 'typeClass'=>\app\types\IntegerType::class],
			'comp_name' => ['Имя компьютера (FQDN или DOMAIN\hostname)', 'typeClass'=>\app\types\StringType::class],
			'user_login' => ['Логин пользователя', 'typeClass'=>\app\types\StringType::class],
		];
	}



	/**
     * @return ActiveQuery
     */
    public function getLicGroups()
    {
        return $this->hasMany(LicGroups::className(), ['lic_types_id' => 'id']);
    }


	public static function fetchNames(){
		$list= static::find()
			->select(['id','descr'])
			->all();
		return yii\helpers\ArrayHelper::map($list, 'id', 'descr');
	}

}
