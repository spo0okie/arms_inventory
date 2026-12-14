<?php

namespace app\models;


use app\models\base\ArmsModel;
use app\models\links\LicLinks;
use app\models\traits\LicKeysModelCalcFieldsTrait;
use voskobovich\linker\updaters\ManyToManySmartUpdater;
use yii\base\InvalidConfigException;
use yii\db\ActiveQuery;
use yii\db\Expression;
use yii\db\Query;

/**
 * This is the model class for table "lic_keys".
 *
 * @property int $id id
 * @property int      $lic_items_id Закупка
 * @property array    $softIds Ссылка на софт
 * @property array    $arms_ids
 * @property array    $comps_ids Ссылка на ОСи
 * @property array    $users_ids Ссылка на пользователей
 * @property string   $key_text Ключ
 * @property string   $keyShort начало и конец ключа (чтобы не палить везде ключ целиком)
 * @property string   $comment Дополнительно
 * @property string   $sname
 * @property string   $dname
 * @property LicItems $licItem закупка
 * @property Techs[]  $arms АРМы
 * @property Comps[]  $comps
 * @property Users[]  $users
 */
class LicKeys extends ArmsModel
{
	use LicKeysModelCalcFieldsTrait;
	
	public static $title='Лиц. ключи';
	public static $titles='Лиц. ключи';
	/** Сохранённые раскладки списка ключей используют ID без суффикса -index. */
	public static $indexGridId='lic-keys';
	/** Закупка задаёт владельца нового ключа. */
	public static $indexCreateFrom=[
		'model'=>LicItems::class,
		'hint'=>'Откройте карточку закупки и на вкладке «Ключи» нажмите «Добавить ключ».',
	];

	public static function modelDescription(): string
	{
		return 'Лицензионные ключи: учёт ключей активации с привязкой к закупкам и объектам, где они использованы.';
	}
	
	public $linkComment=null; //комментарий, добавляемый при привязке лицензий
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'lic_keys';
    }

	/**
	 * В списке поведений прикручиваем many-to-many contracts
	 * @return array
	 */
	public function getLinksSchema()
	{
		$model=$this;
		return [
			'lic_items_id' => [LicItems::class,'lic_keys_ids'],
			'arms_ids' => [Techs::class,'lic_keys_ids', 'updater' => [
				'class' => ManyToManySmartUpdater::class,
				'viaTableAttributesValue' => LicLinks::fieldsBehaviour($model),
			]],
			'comps_ids' => [Comps::class,'lic_keys_ids', 'updater' => [
				'class' => ManyToManySmartUpdater::class,
				'viaTableAttributesValue' => LicLinks::fieldsBehaviour($model),
			]],
			'users_ids' => [Users::class,'lic_keys_ids', 'updater' => [
				'class' => ManyToManySmartUpdater::class,
				'viaTableAttributesValue' => LicLinks::fieldsBehaviour($model),
			]],
		];
	}


    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['lic_items_id', 'key_text'], 'required'],
            [['lic_items_id'], 'integer'],
	        [['arms_ids','comps_ids','users_ids'], 'each', 'rule'=>['integer']],
            [['key_text', 'comment','linkComment'], 'string'],
        ];
    }

	/**
	 * {@inheritdoc}
	 */
	public function attributeData()
	{
		return [
			'comment' => [
				'Комментарий',
				//был ключ 'comment' вместо 'hint' (опечатка) - подсказка не отображалась
				'hint' => 'Все что стоит знать об этом ключе кроме информации в остальных полях',
				'type' => 'text',
				'typeClass' => \app\types\TextType::class,
			],
			'lic_items_id' => [
				'Закупка',
				// Подпись закупки содержит название группы.
				'join'=>'licItem.licGroup',
				'hint' => 'К какой закупке лицензий относятся эти ключи. Тут надо внимательно отнестись, чтобы не вносить путаницу.',
				'placeholder' => 'Выберите закупку',
				'typeClass' => \app\types\LinkType::class,
			],
			'lic_item' => ['alias'=>'lic_items_id',	],
			'arms_ids' => [
				'Привязанные АРМ(ы)',
				'hint' => 'К какому рабочему ПК привязан ключ',
				'placeholder' => 'Ключ не привязан к АРМ',
				'typeClass' => \app\types\LinkType::class,
			],
			'comps_ids' => [
				'Привязанные ОС/ВМ',
				'hint' => 'К какой операционной системе привязан ключ',
				'placeholder' => 'Ключ не привязан к ОС/ВМ',
				'typeClass' => \app\types\LinkType::class,
			],
			'users_ids' => [
				'Привязанный(е) пользователь(и)',
				'hint' => 'К какому пользователю(пользователям) привязан ключ',
				'placeholder' => 'Ключ не привязан к пользователям',
				'typeClass' => \app\types\LinkType::class,
			],
			'links' => [
				'Привязки',
				'typeClass' => \app\types\UrlsType::class,
				//колонка рендерит привязанные объекты - без жадной загрузки
				//каждый ключ грузил бы их отдельными запросами
				'join' => ['arms','comps','users'],
			],
			'key_text' => [
				'Ключ',
				'hint' => 'Текст ключа / серийный номер / что бы то ни было, что используется для активации продукта',
				'placeholder' => 'Введите ключ',
				'typeClass' => \app\types\StringType::class,
			],
			'linkComment' => [
				'Пояснение к добавляемым привязкам',
				'hint' => 'На каком основании эти лицензии закрепляются за добавленными выше объектами. Чтобы спустя время не было вопросов, а кто и зачем эту лицензию туда выделил (уже существующие привязки не меняются, только новые)',
				'typeClass' => \app\types\StringType::class,
			],
			'serviceEffective'=>[
				'Сервис (с учетом закупки)',
				'hint'=>'Сервис закупки этого ключа (или типа лицензий, если у закупки не задан)',
				'ref'=>Services::class,
				'typeClass' => \app\types\LinkType::class,	//возвращает объект Services (ссылку)
				//эффективное значение: тянется через licItem (владелец), НЕ дерево parentAttr,
				//поэтому нотация *Effective (getServiceEffective), а не *Recursive/is_inheritable
			],
			//search fields
			'comp_name' => ['Имя компьютера (FQDN или DOMAIN\\hostname)','typeClass'=>\app\types\StringType::class],
			'user_login' => ['Логин пользователя','typeClass'=>\app\types\StringType::class],
			'product_id' => ['ID лицензируемого программного обеспечения (Soft)','typeClass'=>\app\types\IntegerType::class],

		];
	}
	
	
	/**
	 * Возвращает АРМы, к которым может быть привязан ключ
	 * @return ActiveQuery
	 * @throws InvalidConfigException
	 */
	public function getArms()
	{
		return $this->hasMany(Techs::class, ['id' => 'arms_id'])
			->viaTable('{{%lic_keys_in_arms}}', ['lic_keys_id' => 'id']);
	}
	
	
	/**
	 * Возвращает АРМы, к которым может быть привязан ключ
	 * @return ActiveQuery
	 * @throws InvalidConfigException
	 */
	public function getComps()
	{
		return $this->hasMany(Comps::class, ['id' => 'comps_id'])
			->viaTable('{{%lic_keys_in_comps}}', ['lic_keys_id' => 'id']);
	}
	
	
	/**
	 * Возвращает АРМы, к которым может быть привязан ключ
	 * @return ActiveQuery
	 * @throws InvalidConfigException
	 */
	public function getUsers()
	{
		return $this->hasMany(Users::class, ['id' => 'users_id'])
			->viaTable('{{%lic_keys_in_users}}', ['lic_keys_id' => 'id']);
	}
	
	
	/**
	 * @return ActiveQuery
	 */
	public function getLicItem()
	{
		return $this->hasOne(LicItems::class, ['id' => 'lic_items_id']);
	}


	/**
	 * Число занятых ключей и привязок к АРМ по закупкам страницы.
	 * @return array<int,array{used:int,arms:int}>
	 */
	public static function usageByItem(array $itemIds): array
	{
		if (!$itemIds) return [];
		$assigned=null;
		foreach (LicLinks::$objTypes as $type) {
			// Внутренний JOIN отбрасывает ссылки на отсутствующие объекты.
			// UNION сохраняет каждую пару ключ–АРМ один раз, не перемножая три коллекции.
			$part=self::find()->select([
				'lic_keys.lic_items_id','lic_keys.id',
				'arm_id'=>$type==='arms' ? 'techs.id' : new Expression('NULL'),
			])->innerJoinWith($type,false)->where(['lic_keys.lic_items_id'=>$itemIds]);
			if ($assigned===null) $assigned=$part;
			else $assigned->union($part);
		}
		// Один и тот же ключ может быть назначен и пользователю, и нескольким ОС или АРМ.
		return (new Query())->from(['assigned'=>$assigned])
			->select(['lic_items_id','used'=>'COUNT(DISTINCT id)','arms'=>'COUNT(arm_id)'])
			->groupBy('lic_items_id')->indexBy('lic_items_id')->all();
	}

	public function getSoftIds ()
	{
		return $this->licItem->softIds;
	}

	
	/**
	 * @inheritdoc
	 */
	public function beforeSave($insert)
	{
		if (parent::beforeSave($insert)) {
			//fix: https://github.com/spo0okie/arms_inventory/issues/16
			//если привязаны к АРМ,
			//и есть licItem (а как его может не быть вы спросите, а так: если мы делаем clearReverseLinks()
			if (is_array($this->arms_ids)&&count($this->arms_ids)&&($this->licItem)) {
				//то ищем эти АРМ в закупке и группе
				if (count($licArms=array_intersect($this->arms_ids,$this->licItem->arms_ids??[]))) {
					$this->licItem->arms_ids=array_diff($this->licItem->arms_ids,$licArms);
					$this->licItem->save();
				}
				if (count($groupArms=array_intersect($this->arms_ids,$this->licItem->licGroup->arms_ids))) {
					$this->licItem->licGroup->arms_ids=array_diff($this->licItem->licGroup->arms_ids,$groupArms);
					$this->licItem->licGroup->save();
				}
			}
			
			return true;
		}
		return false;
	}
}
