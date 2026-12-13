<?php

namespace app\models;

use app\helpers\ArrayHelper;
use app\models\base\ArmsModel;
use app\models\traits\AclsFieldTrait;
use app\models\traits\NetworksModelCalcFieldsTrait;
use PhpIP;
use yii\base\InvalidConfigException;
use yii\db\ActiveQuery;


/**
 * This is the model class for table "networks".
 *
 * @property int $id
 * @property string $name
 * @property string $sname
 * @property string $text_addr
 * @property string $text_dhcp
 * @property string $segmentCode
 * @property string $readableRouter
 * @property string $readableDhcp
 * @property string $comment
 * @property string $notepad
 * @property string $ranges
 * @property string $links
 * @property int $vlan_id
 * @property int $segments_id
 * @property int $addr
 * @property int $mask
 * @property int $capacity
 * @property int $used
 * @property int $router
 * @property int $usedPercent
 * @property int $dhcp
 * @property int $archived
 * @property array $dhcpList
 * @property array $rangesList
 * @property NetVlans $netVlan
 * @property NetDomains $netDomain
 * @property Segments $segment
 * @property NetIps $firstUnusedIp
 * @property Acls[] $acls
 * @property NetIps[] $ips
 * @property NetIps[] $ipsByAddr
 * @property OrgInet[] $orgInets
 * @property Places $place
 * @property Comps[] $comps
 * @property Techs[] $techs
 */
class Networks extends ArmsModel
{
	use AclsFieldTrait,NetworksModelCalcFieldsTrait;
	private $_IPv4Block=null;
	private $ips_cache=null;
	private $first_unused_cache=null;
	private $dhcp_list_cache=null;
	private $ranges_cache=null;

	public static $titles='Сети';
	// Ту же раскладку используем в сегменте и в подсказке для свободного IP.
	public static $defaultColumns=['name','segment','comment','vlan','domain','usage'];
	public static $addButtonText='Новая';
	public static $indexPjax=true;

	public static function modelDescription(): string
	{
		return 'IP сети: подсети с масками, сегментами и VLAN; адреса сетей связываются с ОС и оборудованием.';
	}
	public static $title='Сеть';

	public static $latinNameHint='<br>'
	. '<i>'
	. '<b>Hint:</b> Рекомендуется написание латиницей без пробелов<br>'
	. 'чтобы можно было использовать сквозное именование в инвентаризации,<br>'
	. 'коммутаторах, маршрутизаторах, гипервизорах, фаерволах и т.п.'
	. '</i>';

	public $text_router;
	public $domain;



    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'networks';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
			[['text_addr'],'required'],
			[['text_addr'],'ip','ipv6'=>false,'subnet'=>true],
			[['text_router'], 'ip','ipv6'=>false],
			['text_dhcp', 'filter', 'filter' => function ($value) {
				return NetIps::filterInput($value);
			}],
            [['name'], 'string', 'max' => 255],
			[['comment','notepad','links','ranges'], 'safe'],
			[['vlan_id', 'segments_id', 'archived'], 'integer'],
			// L3-сеть должна принадлежать конкретному L2-домену через локальный VLAN.
			[['vlan_id'], 'exist', 'targetClass' => NetVlans::class, 'targetAttribute' => 'id',
				'filter' => ['not', ['domain_id' => null]],
				'message' => 'Выберите VLAN с L2-доменом; резерв номера VLAN нельзя привязать'],
			[['segments_id'], 'exist', 'skipOnError' => true, 'targetClass' => Segments::class, 'targetAttribute' => ['segments_id' => 'id']],
		];
    }

	public $linksSchema=[
		// Сеть может принадлежать только локальному VLAN с L2-доменом.
		'vlan_id'=>		[NetVlans::class,'networks_ids','role'=>'real'],
		'segments_id'=>	[Segments::class,'networks_ids'],
		'org_inets_ids'=>[OrgInet::class,'networks_id'],
	];

	/**
	 * {@inheritdoc}
	 */
	public function attributeData()
	{
		return ArrayHelper::recursiveOverride(parent::attributeData(),[
			'id' => ['ID','typeClass'=>\app\types\IntegerType::class],
			'addr' => ['alias'=>'text_addr'],
			'comment' => [
				'Описание',
				'hint' => 'Короткое описание сети',
				'typeClass'=>\app\types\TextType::class,
			],
			'capacity' => [
				'Ёмкость',
				'hint'=>'Общее количество адресов в сети (включая адрес сети и широковещательный). '
					.'Вычисляется из маски сети',
				'readOnly'=>true,
				'typeClass'=>\app\types\IntegerType::class,
			],
			'dhcp' => ['alias'=>'text_dhcp'],
			'domain_id' => [
				'Домен',
				'typeClass'=>\app\types\LinkType::class,
			],
			'domain' => ['alias'=>'domain_id'],
			'mask' => [
				'Маска',
				'hint' => 'Маска сети (в понятной нотации 255.255.255.0)',
				'typeClass'=>\app\types\IntegerType::class,
			],
			'maxHosts' => ['Допустимое количество узлов','typeClass'=>\app\types\IntegerType::class],
			'netDomain' => ['alias'=>'domain_id'],
			'name' => [
				'Название сети',
				'hint' => 'Короткое понятное название' . static::$latinNameHint,
				'typeClass'=>\app\types\StringType::class,
			],
			//параметр неточного (LIKE) поиска REST API /api/networks?name-like=...
			//объявлен здесь, чтобы резолвер типов видел его как строку (см. NetworksController::$searchFields)
			'name-like' => ['alias'=>'name'],
			'notepad' => [
				'Подробно',
				'hint' => 'Подробное описание сети',
				'type' => 'text',
				'typeClass'=>\app\types\TextType::class,
			],
			'ranges' => [
				'Диапазоны',
				'hint' => 'Диапазоны адресов для более удобного IPAM<br>'
					.'Например:<br>'
					.'1-29 Статика<br>'
					.'30-249 DHCP<br>'
					.'250-254 Резерв',
				'type'=>'text',
				'typeClass'=>\app\types\TextType::class,
			],
			'readableBroadcastIp' => ['Широковещательный IP','readOnly'=>true,'typeClass'=>\app\types\StringType::class],
			'readableDhcp' => ['alias'=>'dhcp'],
			'readableFirstIp' => ['Первый доступный IP','readOnly'=>true,'typeClass'=>\app\types\StringType::class],
			'readableLastIp' => ['Последний доступный IP','readOnly'=>true,'typeClass'=>\app\types\StringType::class],
			'readableNetMask' => ['alias'=>'mask'],
			'readableNetworkIp' => ['IP сети','readOnly'=>true,'typeClass'=>\app\types\StringType::class],
			'readableRouter' => ['alias'=>'text_router'],
			'readableWildcard' => ['Обратная маска','readOnly'=>true,'typeClass'=>\app\types\StringType::class],
			'router' => ['alias'=>'text_router'],
			'text_addr' => [
				'Адрес и маска',
				'hint' => 'Адрес и маска сети (в десятичной нотации 192.168.1.0/24)',
				'type' => 'ips',
				'typeClass'=>\app\types\IpNetType::class,
			],
			'text_dhcp' => [
				'DHCP сервер',
				'hint' => 'Кто является DHCP сервером (опционально)',
				'type' => 'ips',
				'typeClass'=>\app\types\IpType::class,
			],
			'text_router' => [
				'Шлюз',
				'hint' => 'Кто является шлюзом в сети (опционально)',
				'type' => 'ips',
				'typeClass'=>\app\types\IpType::class,
			],
			'usage' => ['Занято','typeClass'=>\app\types\IntegerType::class],
			'used' => [
				'Использовано',
				'hint'=>'Количество занятых IP адресов этой сети (записей в реестре IP адресов)',
				'readOnly'=>true,
				'typeClass'=>\app\types\IntegerType::class,
			],
			'usedPercent' => [
				'Использовано (%)',
				'hint'=>'Процент занятых адресов от ёмкости сети.<br>'
					.'Цвет индикатора заполненности:<br>'
					.'синий — до 15% (сеть почти пустая),<br>'
					.'зелёный — 16-75% (нормальное заполнение),<br>'
					.'жёлтый — 76-90% (сеть скоро заполнится),<br>'
					.'красный — свыше 90% (свободных адресов почти нет)',
				'readOnly'=>true,
				'typeClass'=>\app\types\IntegerType::class,
			],
			'vlan_id' => [
				'Vlan',
				'hint' => 'Локальный VLAN, в котором находится сеть. Глобальный резерв номера выбрать нельзя: сначала создайте VLAN в нужном L2-домене.',
				'placeholder' => 'Выберите VLAN',
				'typeClass'=>\app\types\LinkType::class,
			],
			'segments_id' => [
				Segments::$title,
				'hint' => 'К какому сегменту относится эта сеть',
				'placeholder' => 'Выберите Сегмент ИТ',
				'typeClass'=>\app\types\LinkType::class,
			],
			'segment' => ['alias'=>'segments_id'],
		]);
	}

	/**
	 * Дополнительные поля для REST API (?expand=...).
	 * В самой таблице адреса лежат числами (addr/mask/router/dhcp), поэтому
	 * читаемые представления и вычисляемые характеристики сети отдаются по запросу.
	 * Тяжёлые обходы (comps/techs/firstUnusedIp) сюда намеренно не включены.
	 * @return array
	 */
	public function extraFields()
	{
		$extra=[
			'readableNetworkIp',
			'readableNetMask',
			'readableWildcard',
			'readableBroadcastIp',
			'readableFirstIp',
			'readableLastIp',
			'readableRouter',
			'readableDhcp',
			'capacity',
			'maxHosts',
			'used',
			'usedPercent',
			'segment',
		];
		return array_merge(parent::extraFields(),array_combine($extra,$extra));
	}

	public function getPlace()
	{
		if (!is_object($this->netDomain)) return null;
		return $this->netDomain->place;
	}

	/**
	 * @return ActiveQuery
	 */
	public function getNetVlan()
	{
		return $this->hasOne(NetVlans::class, ['id' => 'vlan_id']);
	}

	/**
	 * @return NetDomains
	 */
	public function getNetDomain()
	{
		return is_object($this->netVlan)?$this->netVlan->netDomain:null;
	}

	/**
	 * Name for search
	 * @return string
	 */
	public function getSname()
	{
		return $this->text_addr. ($this->name?(' ('.$this->name.')'):'');
	}


	/**
	 * читаемый DHCP
	 * @return string
	 * @noinspection PhpUnusedFunctionInspection
	 */
	public function getReadableDhcp()
	{
		return empty($this->dhcp)?'':long2ip($this->dhcp);
	}

	/**
	 * @return ActiveQuery
	 * @throws InvalidConfigException
	 */
	public function getOrgInets()
	{
		return $this->hasMany(OrgInet::class, ['id' => 'org_inets_id'])
			->viaTable('{{%org_inets_in_networks}}', ['networks_id' => 'id']);
	}

	/**
	 * @return ActiveQuery
	 */
	public function getAcls()
	{
		return $this->hasMany(Acls::class, ['networks_id' => 'id']);
	}

	public function getComps()
	{
		if (isset($this->attrsCache['comps'])) return $this->attrsCache['comps'];
		$comps=[];
		foreach ($this->ips as $ip) {
			foreach ($ip->comps as $comp) {
				$comps[$comp->id]=$comp;
			}
		}
		return $this->attrsCache['comps']=$comps;
		/*return $this->hasMany(Comps::class, ['id' => 'comps_id'])
			->from(['ip_comps'=>Comps::tableName()])
			->viaTable('{{%ips_in_comps}}', ['ips_id' => 'id'])
			->via('ips');*/
	}

	public function getTechs()
	{
		if (isset($this->attrsCache['techs'])) return $this->attrsCache['techs'];
		$techs=[];
		foreach ($this->ips as $ip) {
			foreach ($ip->techs as $tech) {
				$techs[$tech->id]=$tech;
			}
		}
		return $this->attrsCache['techs']=$techs;
	}

	public function getIncomingAcesEffective()
	{


		if (isset($this->attrsCache['incomingAcesEffective']))
			return $this->attrsCache['incomingAcesEffective'];

		$this->attrsCache['incomingAcesEffective']=$this->getIncomingAces();

		//доступы к сегменту этой сети — доступы и в саму сеть (сегмент разворачивается
		//в свои подсети, docs/dev/access-chains.md, §6)
		if (is_object($this->segment)) {
			$this->attrsCache['incomingAcesEffective']=ArrayHelper::recursiveOverride(
				$this->attrsCache['incomingAcesEffective'],
				$this->segment->getIncomingAces()
			);
		}

		foreach ($this->ips as $ip) {
			$this->attrsCache['incomingAcesEffective']=ArrayHelper::recursiveOverride(
				$this->attrsCache['incomingAcesEffective'],
				$ip->getIncomingAces()
			);

			foreach ($ip->comps as $comp) {
				$this->attrsCache['incomingAcesEffective']=ArrayHelper::recursiveOverride(
					$this->attrsCache['incomingAcesEffective'],
					$comp->getIncomingAces()
				);
				foreach ($comp->services as $service) {
					$this->attrsCache['incomingAcesEffective']=ArrayHelper::recursiveOverride(
						$this->attrsCache['incomingAcesEffective'],
						$service->getIncomingAces()
					);
				}
			}

			foreach ($ip->techs as $tech) {
				$this->attrsCache['incomingAcesEffective']=ArrayHelper::recursiveOverride(
					$this->attrsCache['incomingAcesEffective'],
					$tech->getIncomingAces()
				);
				foreach ($tech->services as $service) {
					$this->attrsCache['incomingAcesEffective']=ArrayHelper::recursiveOverride(
						$this->attrsCache['incomingAcesEffective'],
						$service->getIncomingAces()
					);
				}
			}
		}

		return $this->attrsCache['incomingAcesEffective'];
	}

	/**
	 * читаемый Router
	 * @return string
	 */
	public function getReadableRouter()
	{
		return empty($this->router)?'':long2ip($this->router);
	}

	/**
	 * емкость сети
	 * @return int|null
	 */
	public function getCapacity()
	{
		if (is_numeric($this->mask)) return (int)pow(2,(32-$this->mask));
		return null;
	}

	/**
	 * @return PhpIP\IPv4Block
	 */
	public function IPv4Block()
	{
		if (is_object($this->_IPv4Block)) return $this->_IPv4Block;
		return $this->_IPv4Block=PhpIP\IPv4Block::create($this->text_addr);
	}

	public function getReadableNetMask()
	{
		return $this->IPv4Block()->getNetmask()->humanReadable();
	}

	public function getReadableWildcard()
	{
		return $this->IPv4Block()->getNetmask()->bit_negate()->humanReadable();
	}

	public function getReadableNetworkIp()
	{
		return $this->IPv4Block()->getFirstIp()->humanReadable();
	}

	public function getReadableFirstIp()
	{
		return $this->IPv4Block()->getFirstIp()->plus(1)->humanReadable();
	}

	public function getReadableBroadcastIp()
	{
		return $this->IPv4Block()->getLastIp()->humanReadable();
	}

	public function getReadableLastIp()
	{
		return $this->IPv4Block()->getLastIp()->minus(1)->humanReadable();
	}

	public function containsIp($ip)
	{
		return $ip->isIn($this);
	}

	public function getMaxHosts()
	{
		return max(1,$this->capacity-2);
	}

	/**
	 * Network
	 * @return ActiveQuery|Networks
	 */
	public function getIps()
	{
		return $this->hasMany(NetIps::class, ['networks_id'=>'id'])->orderBy(['addr'=>SORT_ASC]);
	}

	public function getIpsByAddr()
	{
		if (is_null($this->ips_cache))
			$this->ips_cache=\yii\helpers\ArrayHelper::index($this->ips,'addr');

		return $this->ips_cache;
	}

	/**
	 * DHCP сервера в виде массива long
	 * @return array
	 */
	public function getDhcpList() {
		if (is_null($this->dhcp_list_cache))
			$this->dhcp_list_cache=NetIps::ipList2long($this->text_dhcp);
		return $this->dhcp_list_cache;
	}

	/**
	 * Возвращает поле ranges из множества строк вида 1-14 бла бла бла
	 * в виде массива из [1,14,"бла бла бла"]
	 * @return array
	 */
	public function getRangesList() {
		if (is_null($this->ranges_cache)) {
			$this->ranges_cache=[];
			$match=null;
			foreach (explode("\n",$this->ranges??'') as $line) {
				if (preg_match('/^(\d+)\s*-\s*(\d+)\s+(.+)$/',$line,$match)===1) {
					//убираем лишние пробелы
					$line=preg_replace('/^(\d+)\s*-\s*(\d+)\s+(.+)/', '\1-\2 \3', $line);
					$tokens = explode(' ', $line);
					$bounds = explode('-', $tokens[0]);
					unset ($tokens[0]);
					$this->ranges_cache[] = [
						$bounds[0],
						$bounds[1],
						trim(implode(' ', $tokens)),
					];
				}
			}
		}
		return $this->ranges_cache;
	}

	/**
	 * Первый свободный IP
	 * @noinspection PhpUnusedFunctionInspection
	 */
	public function getFirstUnusedIp()
	{
		if (is_null($this->first_unused_cache)) {
			$first=($this->capacity>=4)?1:0;
			$last=($this->capacity>=4)?$this->capacity:$this->capacity-1;
			for ($i=$first; $i<$last; $i++) {
				$addr=$this->addr+$i;
				if (!isset($this->ipsByAddr[$addr])) {
					$this->first_unused_cache=new NetIps();
					//$this->first_unused_cache->addr=$addr;
					$this->first_unused_cache->text_addr=long2ip($addr);
					$this->first_unused_cache->beforeSave(true);
					return $this->first_unused_cache;
				}
			}
			$this->first_unused_cache=false;
		}
		return $this->first_unused_cache;
	}

	/**
	 * @return ActiveQuery|Segments
	 */
	public function getSegment()
	{
		return $this->hasOne(Segments::class, ['id' => 'segments_id']);
	}



	/**
	 * занято адресов
	 * @return int|null
	 */
	public function getUsed()
	{
		if (!is_null($count=$this->loaderCount('ips'))) return $count;
		if (is_array($this->ips)) return count($this->ips);
		return 0;
	}

	/**
	 * Процент использования сети
	 * @return int|null
	 */
	public function getUsedPercent()
	{
		if (is_numeric($this->capacity) && ($this->capacity>2) && is_numeric($this->used)) {
			return (int)(100 * $this->used / ($this->capacity));
		}
		return null;
	}

	/**
	 * Network
	 * @param null $addr
	 * @param null $mask
	 * @return NetIps[]
	 */
	public function findIps($addr=null,$mask=null)
	{
		if (is_null($addr)) $addr=$this->addr;
		if (is_null($mask)) $mask=$this->mask;
		return NetIps::find()->where(['AND',
			['>=','addr',$addr],
			['<','addr',$addr+(int)pow(2,(32-$mask))]
			])->all();
	}

	/**
	 * @param $i
	 * @return NetIps|null
	 * @noinspection PhpUnusedFunctionInspection
	 */
	public function fetchIp($i)
	{
		return $this->ipsByAddr[$this->addr+$i]??null;
		//foreach ($this->ips as $ip) if ($ip->addr == $this->addr+$i) return $ip;
		//return null;
	}

	/**
	 * Имея текстовый список IP/MASK возвращает ids объектов IP сетей
	 * @param      $text
	 * @return int[]
	 */
	public static function fetchNetworkIds($text) {
		if (!count($items=explode("\n",$text))) return[];
		$ids=[];
		foreach ($items as $item) {
			$item=trim($item);
			if (strlen($item)) {
				if (strpos($item,'/')!==false) {
					/** @var Networks $network */
					$network=static::find()->where(['text_addr'=>$item])->one();
					if (is_object($network))
						$ids[]=$network->id;
				}

			}
		}
		return $ids;
	}

	/**
	 * @inheritdoc
	 */
	public function beforeSave($insert)
	{
		if (parent::beforeSave($insert)) {
			$addr=new PhpIP\IPv4Block($this->text_addr);
			$this->addr=$addr->getNetworkAddress()->numeric();
			$this->mask=$addr->getPrefixLength();
			$this->text_addr=$addr->getNetworkAddress()->humanReadable().'/'.$this->mask;

			if (!empty($this->text_router)) $this->router=ip2long($this->text_router);
			return true;
		}
		return false;
	}

	public function afterSave($insert, $changedAttributes)
	{
		parent::afterSave($insert, $changedAttributes);

		//NetIps::updateAll([])

		if ($insert || isset($changedAttributes['addr']) || isset($changedAttributes['mask'])) {
			$totalIps=[];

			//previous
			foreach ($this->ips as $ip)
				$totalIps[$ip->id]=$ip;

			//new
			foreach ($this->findIps() as $ip)
				$totalIps[$ip->id]=$ip;

			foreach ($totalIps as $ip) $ip->save();
		}

	}

	/**
	 * проверяет что все строки текстового атрибута $attribute, содержащие маску это существующие IP сети
	 * @param $model
	 * @param $attribute
	 */
	public static function validateInput(&$model,$attribute) {
		//сначала проверим, что тут нет посторонних строк, только адреса с маской или без
		NetIps::validateInput($model,$attribute);
		/** @var ArmsModel $model */
		//если есть строки которые вообще не являются адресами, то дальше не проверяем
		if ($model->hasErrors($attribute)) return;
		$items=explode("\n",$model->$attribute);
		foreach ($items as $item) if (strlen(trim($item))) {
			if (strpos($item, '/') !== false) {
				/** @var Networks $network */
				$network = static::find()->where(['text_addr' => $item])->one();
				if (!is_object($network))
					$model->addError($attribute, "Сеть $item не найдена в инвентаризации. Нельзя предоставить доступ не объявленной сети");
			}
		}
	}


	/** Возвращает список всех элементов
    * @return array|mixed|null
    */
	public static function fetchNames(){
		$list= static::find()
			//->joinWith('some_join')
			//->select(['id','name'])
			->orderBy(['text_addr'=>SORT_ASC])
			->all();
		return \yii\helpers\ArrayHelper::map($list, 'id', 'sname');
	}
}
