<?php

namespace app\models;

use app\models\base\ArmsModel;
use Yii;
use yii\db\ActiveQuery;
use yii\helpers\ArrayHelper;

/**
 * This is the model class for table "net_domains".
 *
 * @property int $id
 * @property string $name
 * @property string $comment
 * @property int $tech_id
 * @property int $marker_id Цветовой маркер
 * @property Places $place
 * @property Markers $marker
 */
class NetDomains extends ArmsModel
{
	use \app\models\traits\MarkerOwnerTrait;

	public static $title='L2 Домен';
	public static $titles='L2 Домены';
	public static $addButtonText='Создать';

	public static function modelDescription(): string
	{
		return 'Домены L2: группируют VLAN по физическим доменам коммутации.';
	}
	
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'net_domains';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
			[['name'], 'string', 'max' => 255],
			[['places_id','marker_id'],'integer'],
			[['comment'], 'safe'],
        ];
    }

	public $linksSchema=[
		'places_id'=>[Places::class,'net_domains_ids'],
		'net_vlans_ids'=>[NetVlans::class,'domain_id'],
		'marker_id'=>[Markers::class,'net_domains_ids'],
	];

    /**
     * {@inheritdoc}
     */
    public function attributeData()
    {
        return [
            'id' => 'ID',
			'name' => [
				'Название домена',
				'hint' => 'Обычно — территориальное обозначение домена коммутации (площадка, здание)',
			],
			'places_id' => [
				'Помещение',
				'hint' => 'Помещение/площадка где локализован этот L2 Домен',
			],
			'comment' => [
				'Пояснение',
				'hint' => 'Все что нужно знать об этом домене, но что не ясно из названия',
				'type' => 'text',
				'typeClass' => \app\types\TextType::class,
			],
			'marker_id' => [
				'Маркер',
				'hint' => 'Обеспечивает цветовую раскраску домена в интерфейсе.'
					.'<br>Наследуется VLAN`ами домена',
				'placeholder' => 'Без маркера',
			],
        ];
    }
	
	/**
	 * Place
	 * @return Networks|ActiveQuery
	 */
	public function getNetVlans()
	{
		return $this->hasMany(NetVlans::class, ['domain_id' => 'id']);
	}
	
	public function getPlace()
	{
		return $this->hasOne(Places::class, ['id' => 'places_id']);
	}

	/**
	 * Возвращает список всех доменов
	 * @return array|mixed|null
	 */
	public static function fetchNames()
	{
		$list = static::find()
			->orderBy('name')
			->all();
		return ArrayHelper::map($list, 'id', 'name');
	}
}
