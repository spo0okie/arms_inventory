<?php

namespace app\models;

use app\models\base\ArmsModel;
use yii\base\InvalidConfigException;
use yii\db\ActiveQuery;

/**
 * This is the model class for table "partners".
 *
 * @property int $id id
 * @property string $inn ИНН
 * @property string $kpp КПП
 * @property string $uname Юр. название
 * @property string $bname Бренд
 * @property string $sname Имя для поиска (юр название и бренд)
 * @property string $comment Комментарий
 * @property string $prefix Префикс именования оборудования
 * @property string $cabinet_url Урл личного кабинет
 * @property string $support_tel Тел. тех. поддержки
 *
 * @property Contracts[] $docs
 * @property Contracts[] $contracts
 * @property Contracts[] $invoices
 * @property Services[] $services
 * @property Users[] $users
 * @property OrgStruct[] $orgStructs
 * @property Techs[] $techs
 */
class Partners extends ArmsModel
{

	public static $title="Контрагент";
	public static $titles="Контрагенты";
	/** Подпись кнопки создания в общем списке. */
	public static $addButtonText='Новый';

	public static function modelDescription(): string
	{
		return 'Контрагенты: организации (поставщики, провайдеры, обслуживаемые юрлица) — реквизиты, контакты, документы и услуги.';
	}


	public static $all_items=null; //кэш всей таблицы
	public static $names_cache=null; //кэш сортированных имен

	public static $syncKey='uname';
	public static $syncableFields=['inn','kpp','uname','bname','cabinet_url','support_tel'];


    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return 'partners';
    }

	public $linksSchema=[
		'contracts_ids' =>	[Contracts::class,'partners_ids'],
		'services_ids' =>	[Services::class,'partners_id'],
		'users_ids' =>		[Users::class,'org_id']
	];

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['inn', 'uname', 'bname'], 'required'],
            [['comment','support_tel','cabinet_url'], 'string'],
            [['inn'], 'string', 'max' => 12],
            [['kpp'], 'string', 'max' => 9],
			[['prefix'], 'string', 'max' => 5],
			[['uname', 'bname','alias'], 'string', 'max' => 255],
        ];
    }

    /**
     * @inheritdoc
     */
    public function attributeData()
    {
        return [
            'id' => ['id','typeClass'=>\app\types\IntegerType::class],
			'inn' => [
				'ИНН',
				'hint' => 'Нужен для идентификации контрагента и прикрепления документов',
				'typeClass'=>\app\types\StringType::class,
			],
			'kpp' => [
				'КПП',
				'hint' => 'Вместе с ИНН нужен для идентификации контрагента и прикрепления документов',
				'typeClass'=>\app\types\StringType::class,
			],
			'inn_kpp' => ['ИНН/КПП','typeClass'=>\app\types\StringType::class],
            'uname' => [
            	'Юр. название',
				'hint' => 'Как в документах, только форму собственности не расписываем,<br>'
					.'пишем сокращенно: АО "Рога &amp; Копыта" (Не Акционерное Общество)',
				'typeClass'=>\app\types\StringType::class,
			],
			'bname' => [
				'Бренд',
				'hint'=>'Публичное имя, под которым контрагент известен '
					.'(вместо юридического «ИП Иванов И.И.»), — как все привыкли его называть',
				'typeClass'=>\app\types\StringType::class,
			],
			'alias' => [
				'Дополнительные названия (алиасы)',
				'hint'=>'Какими еще словами их можно назвать? Будет использоваться при поиске',
				'typeClass'=>\app\types\StringType::class,
			],
			'prefix' => ['Префикс','hint'=>'Префикс для инв. номера оборудования, закрепленного за этой организацией<br>'
				. 'Нужно заполнять, только если<ul>'
				. '<li>Наш ИТ отдел обслуживает эту организацию (и ее оборудование)</li>'
				. '<li>Инв. номер оборудования включает в себя префикс организации</li>'
				. '</ul>','typeClass'=>\app\types\StringType::class
			],
			'sname' => ['Короткое название','typeClass'=>\app\types\StringType::class],
			'fname' => ['Полное название','typeClass'=>\app\types\StringType::class],
            'comment' => [
            	'Комментарий',
				'hint' => 'Любая полезная информация: с кем и какие вопросы решать у этого контрагента — '
				 . 'персональный менеджер, технический специалист, бухгалтер, адреса и контакты.<br>'
				 . 'Удобно просто копировать сюда подписи из почты',
				'type' => 'text',
				'typeClass'=>\app\types\TextType::class,
			],
			'cabinet_url' => [
				'Ссылки',
				//формат заполнения подскажет UrlsType (inputHint)
				'hint'=>'Ссылки на сайт, личный кабинет, форму обращений в тех. поддержку и прочие важные ссылки.',
				'typeClass'=>\app\types\UrlsType::class,
			],
			'support_tel' => [
				'Телефоны тех.поддержки',
				'hint' => 'Контактные телефоны тех. поддержки контрагента, выводятся в его карточке',
				'typeClass'=>\app\types\PhoneType::class,
			],
			'docs' => ['Документы','typeClass'=>\app\types\LinkType::class],
			'services' => [
				'Услуги',
				'hint' => 'Услуги, которые оказывает этот контрагент',
				'typeClass'=>\app\types\LinkType::class,
			],
        ];
    }


	/**
	 * Возвращает набор документов контрагента
	 * @return ActiveQuery
	 * @throws InvalidConfigException
	 */
	public function getDocs()
	{
		return $this->hasMany(Contracts::class, ['id' => 'contracts_id'])
			->viaTable('{{%partners_in_contracts}}', ['partners_id' => 'id'])
			->orderBy(['date'=>SORT_DESC]);
	}

	/**
	 * Возвращает набор договоров контрагента
	 * @return ActiveQuery
	 * @throws InvalidConfigException
	 */
	public function getContracts()
	{
		return $this->hasMany(Contracts::class, ['id' => 'contracts_id'])
			->viaTable('{{%partners_in_contracts}}', ['partners_id' => 'id'])
			->where(['like','name',Contracts::$dictionary['contract']]);
	}

	/**
	 * @return ActiveQuery
	 */
	public function getServices()
	{
		return $this->hasMany(Services::class, ['partners_id' => 'id']);
	}


	/**
	 * @return ActiveQuery
	 */
	public function getUsers()
	{
		return $this->hasMany(Users::class, ['org_id' => 'id']);
	}

	/**
	 * Подразделения верхнего уровня орг-структуры контрагента
	 * @return ActiveQuery
	 */
	public function getOrgStructs()
	{
		return $this->hasMany(OrgStruct::class, ['org_id' => 'id'])
			->andWhere(['parent_id' => null])
			->orderBy(['name' => SORT_ASC]);
	}

	/**
	 * Оборудование, закрепленное за контрагентом
	 * @return ActiveQuery
	 */
	public function getTechs()
	{
		return $this->hasMany(Techs::class, ['partners_id' => 'id'])
			->orderBy(['num' => SORT_ASC]);
	}


	/**
	 * Возвращает имя для поиска
	 * @return string
	 */
	public function getSname() {
		if (strpos(mb_strtolower($this->uname),mb_strtolower($this->bname))!==false) return $this->uname;
		return $this->uname.' ('.$this->bname.')';
	}

	/**
	 * Возвращает имя для поиска
	 * @return string
	 */
	public function getLongName() {
		return $this->uname.' ('.$this->bname.')';
	}

	public function getName() {
		return $this->bname?$this->bname:$this->uname;
	}

	public static function fetchAll(){
		if (is_null(static::$all_items)) {
			/** @var Partners $tmp */
			$tmp=static::find()->all();
			static::$all_items=[];
			foreach ($tmp as $item) static::$all_items[$item->id]=$item;
		}
		return static::$all_items;
	}

	public static function fetchItem($id){
		return isset(static::fetchAll()[$id])?
			static::fetchAll()[$id]
			:
			null;
	}

	public static function fetchItems($ids){
		$tmp=[];
		foreach ($ids as $id) $tmp[$id]=static::fetchItem($id);
		return $tmp;
	}

	/**
	 * возвращает элементы, поле которые имеет значение value
	 * @param $field
	 * @param $value
	 * @return array
	 */
	public static function fetchByField($field,$value){
		$tmp=[];
		foreach (static::fetchAll() as $item)
			if ($item->$field == $value) $tmp[$item->id]=$item;
		return $tmp;
	}

/*    public static function fetchNames(){
		$list= static::find()
			->select(['id','uname','bname'])
			->all();
		return yii\helpers\ArrayHelper::map($list, 'id', 'sname');
	}*/

	public static function fetchNames()
	{
		if (!is_null(static::$names_cache)) return static::$names_cache;
		$names=[];
		foreach (static::fetchAll() as $item) $names[$item->id]=$item->sname;
		//$names= ArrayHelper::map(static::fetchAll(), 'id', 'name');
		asort($names);
		return static::$names_cache=$names;
	}


	public static function findByAnyName(string $name)
	{
		return static::find()
			->where(['or',
				['LOWER(uname)'=>mb_strtolower($name)],
				['LOWER(bname)'=>mb_strtolower($name)],
			])->one();
	}
}
