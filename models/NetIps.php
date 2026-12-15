<?php

namespace app\models;

use app\models\base\ArmsModel;
use app\models\traits\AclsFieldTrait;
use PhpIP;
use Throwable;
use voskobovich\linker\LinkerBehavior;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\Exception;
use yii\db\StaleObjectException;
use yii\helpers\ArrayHelper;
use yii\validators\IpValidator;

/**
 * This is the model class for table "net_ips".
 *
 * @property int $id
 * @property int $addr
 * @property int $mask
 * @property int $networks_id
 * @property string $text_addr
 * @property string $name
 * @property string $sname
 * @property string $comment
 * @property Comps[] $comps
 * @property int[] $comps_ids
 * @property int[] $techs_ids
 * @property int[] $aces_ids
 * @property int[] $dns_names_ids
 * @property DnsNames[] $dnsNames
 * @property Techs[] $techs
 * @property Networks $network
 * @property Segments $segment
 * @property Acls[] $acls
 * @property Aces[] $aces
 * @property Users[] $users
 * @property Places $place
 */
class NetIps extends ArmsModel
{
	use AclsFieldTrait;
	//private $network_cache=null;

	public static $title='IP адрес';
	public static $titles='IP адреса';
	public static $addButtonText='Новый';

	public static function modelDescription(): string
	{
		return 'IP адреса: реестр адресов с привязкой к сетям, ОС, оборудованию и пользователям.';
	}

	/**
	 * @var PhpIP\IPv4Block
	 */
	public static $loopbackNet=null;

	/**
	 * @var PhpIP\IPv4Block
	 */
	public static $apipaNet=null;

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'net_ips';
    }

	public $linksSchema=[
		'networks_id'=>[Networks::class],
		'comps_ids'=>[Comps::class,'netIps_ids'],
		'techs_ids'=>[Techs::class,'net_ips_ids'],
		'aces_ids'=>[Aces::class,'netIps_ids'],
		'users_ids'=>[Users::class,'netIps_ids'],
		'dns_names_ids'=>[DnsNames::class,'net_ips_ids'],
	];

	/**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['addr', 'mask','networks_id'], 'integer'],

            [['text_addr'], 'ip', 'ipv6' => false, 'subnet'=>null],
			[['text_addr'], 'required'],
			[['text_addr'], 'unique'],
			[['comment','name'],'string']
        ];
    }

	/**
	 * {@inheritdoc}
	 */
	public function behaviors()
	{
		return [
			[
				'class' => LinkerBehavior::class,
				'relations' => [
					'comps_ids' => 'comps',
					'techs_ids' => 'techs',
					'aces_ids' => 'aces',
					'users_ids' => 'users',
					'dns_names_ids' => 'dnsNames',
				]
			]
		];
	}


	/**
	 * {@inheritdoc}
	 */
	public function attributeData()
	{
		return [
			'id' => ['ID','typeClass'=>\app\types\IntegerType::class],
			'addr' => [
				'Адрес',
				'hint'=>'Числовое представление IP адреса (служебное; заполняется из текстового поля)',
				'typeClass'=>\app\types\IntegerType::class,
			],
			'mask' => [
				'Маска',
				'hint'=>'Числовое представление маски (служебное)',
				'typeClass'=>\app\types\IntegerType::class,
			],
			'networks_id' => [
				'Сеть',
				'hint'=>'IP сеть, к которой относится этот адрес',
			],
			'name' => [
				'Имя',
				'hint'=>'Имя узла, за которым адрес зарезервирован.<br>'
					.'Заполненное имя закрепляет запись: адрес не удалится сам после отвязки оборудования',
				'typeClass'=>\app\types\StringType::class,
			],
			'network' => [
				'Сеть',
				'hint'=>'Сеть, которой принадлежит адрес. Определяется автоматически: '
					.'выбирается самая узкая из объявленных сетей, в диапазон которой попадает адрес',
				'typeClass'=>\app\types\StringType::class,
				'readOnly'=>true,	//Его не надо записывать самому. Он заполняется в onBeforeSave
			],
			'attached' => [
				'Прикреплено к',
				'hint'=>'ОС, оборудование и пользователи, у которых этот адрес указан в поле IP',
				'typeClass'=>\app\types\StringType::class,
			],
			'forwardsIn' => [
				'Доступен снаружи как',
				'hint'=>'Пробросы на этот адрес и на узлы, к которым он привязан: записи доступа с типом '
					.'«проброс», где ресурс — этот адрес или его узел, а субъект — адрес входа',
				'ref'=>\app\models\Aces::class, 'refMulti'=>true,
			],
			'forwardsOut' => [
				'Пробрасывается на',
				'hint'=>'Пробросы с этого адреса: записи доступа с типом «проброс», где этот адрес — '
					.'субъект (адрес входа), а ресурс — узел назначения или его адрес',
				'ref'=>\app\models\Aces::class, 'refMulti'=>true,
			],
			'acls' => [
				'Входящий доступ',
				'hint'=>'Записи доступа, у которых ресурсом обозначен этот адрес или ОС/оборудование, '
					.'к которым он привязан: кто и по каким протоколам ходит на него',
				'typeClass'=>\app\types\LinkType::class,
			],
			'aces' => [
				'Исходящий доступ',
				'hint'=>'Записи доступа, у которых субъектом обозначен этот адрес или ОС/пользователь, '
					.'к которым он привязан: куда и по каким протоколам ходят с него',
				'typeClass'=>\app\types\LinkType::class,
			],
			'dnsNames' => [
				'DNS-имена',
				'hint'=>'DNS-имена, указывающие на этот адрес (помимо hostname узлов, к которым он привязан)',
				'typeClass'=>\app\types\LinkType::class,
			],
			'text_addr' => [
				'Адрес',
				'hint'=>'Опционально можно указать маску (вид 10.0.0.1/24) — тогда она будет '
					.'видна у адресов ОС даже без объявленных сетей.<br>'
					.'На привязку к сети маска не влияет — сеть определяется по самому адресу',
				'type'=>'ips',
				'typeClass'=>\app\types\IpType::class,
			],
			'comment' => [
				'Комментарий',
				'hint' => 'Заметка об адресе: зачем зарезервирован, чем плох, когда освободится.<br>'
					.'Заполненный комментарий закрепляет запись: адрес не удалится сам после отвязки оборудования',
				'typeClass'=>\app\types\StringType::class,
			]
		];
	}

	/**
	 * Name for search
	 * @param string|string[] $ignoreHint
	 * @return string
	 */
	public function getSname($ignoreHint='')
	{
		$hint=$this->name;
		if (!is_array($ignoreHint)) $ignoreHint=[$ignoreHint];
		foreach ($ignoreHint as $ingore) {
			if ($ingore && strtolower($ingore??'')==strtolower($hint??'')) {
				$hint='';
				break;
			}
		}
		return $this->text_addr.(empty($hint)?'':(' ('.$hint.')'));
	}

	/**
	 * Network
	 * @return Networks|ActiveQuery
	 */
	public function getNetwork()
	{
		return $this->hasOne(Networks::class, ['id' => 'networks_id']);
	}

	public function getSegment()
	{
		if (is_object($this->network)) return $this->network->segment;
		return null;
	}

	/**
	 * Network
	 * @return Networks|array|ActiveRecord
	 */
	public function findNetwork()
	{
		return	Networks::find()
			->where(
				['AND',
					['<=','addr',$this->addr],
					['>','addr + Power(2,32-mask)',$this->addr]
				]
			)
			->orderBy(['networks.mask'=>SORT_DESC])
			->one();
	}


	/**
	 * Возвращает привязанные ОС
	 */
	public function getComps()
	{
		return $this->hasMany(Comps::class, ['id' => 'comps_id'])->from(['ip_comps'=>Comps::tableName()])
			->viaTable('{{%ips_in_comps}}', ['ips_id' => 'id']);
	}

	/**
	 * Возвращает привязанные ОС
	 */
	public function getUsers()
	{
		return $this->hasMany(Users::class, ['id' => 'users_id'])->from(['ip_users'=>Users::tableName()])
			->viaTable('{{%ips_in_users}}', ['ips_id' => 'id']);
	}

	/**
	 * Возвращает привязанное оборудование
	 */
	public function getTechs()
	{
		return $this->hasMany(Techs::class, ['id' => 'techs_id'])->from(['ip_techs'=>Techs::tableName()])
			->viaTable('{{%ips_in_techs}}', ['ips_id' => 'id']);
	}

	/**
	 * Возвращает привязанное оборудование
	 */
	public function getAces()
	{
		return $this->hasMany(Aces::class, ['id' => 'aces_id'])->from(['ip_aces'=>Aces::tableName()])
			->viaTable('{{%ips_in_aces}}', ['ips_id' => 'id']);
	}

	/**
	 * @return ActiveQuery
	 */
	public function getAcls()
	{
		return $this->hasMany(Acls::class, ['ips_id' => 'id']);
	}

	/**
	 * Входящие пробросы: на этот адрес и на узлы, к которым он привязан
	 * (docs/dev/access-chains.md, §3)
	 * @return Aces[]
	 */
	public function getForwardsIn()
	{
		if (isset($this->attrsCache['forwardsIn'])) return $this->attrsCache['forwardsIn'];
		if ($this->isNewRecord) return [];
		return $this->attrsCache['forwardsIn']=Aces::findForwardsTo(
			ArrayHelper::getColumn($this->comps,'id'),
			ArrayHelper::getColumn($this->techs,'id'),
			[$this->id]
		);
	}

	/**
	 * Исходящие пробросы: этот адрес — адрес входа
	 * @return Aces[]
	 */
	public function getForwardsOut()
	{
		if (isset($this->attrsCache['forwardsOut'])) return $this->attrsCache['forwardsOut'];
		if ($this->isNewRecord) return [];
		return $this->attrsCache['forwardsOut']=Aces::findForwardsFrom([$this->id]);
	}

	/**
	 * DNS-имена, указывающие на этот адрес
	 * @return ActiveQuery
	 */
	public function getDnsNames()
	{
		return $this->hasMany(DnsNames::class, ['id' => 'dns_names_id'])->from(['ip_dns_names'=>DnsNames::tableName()])
			->viaTable('{{%dns_names_in_ips}}', ['ips_id' => 'id']);
	}

	public function getPlace()
	{
		if (!is_object($this->network)) return null;
		return $this->network->place;
	}


	/**
	 * Отвязать ОС от этого IP и удалить IP если к нему более ничего не привязано
	 * @param $comp_id
	 * @throws Throwable
	 * @throws StaleObjectException
	 */
	public function detachComp($comp_id)
	{
		//если есть привязанные компы
		if (is_array($comps=$this->comps_ids)) {
			//если среди привязанных компов есть нужный
			if (($key = array_search($comp_id, $comps)) !== false) {
				//отрываем комп
				unset($comps[$key]);
				$this->comps_ids=$comps;
				//сохраняем изменения
				$this->save();
			}
		}

		$this->deleteIfEmpty();
	}

	/**
	 * Отвязать ОС от этого IP и удалить IP если к нему более ничего не привязано
	 * @param $tech_id
	 * @throws Throwable
	 * @throws StaleObjectException
	 */
	public function detachTech($tech_id)
	{
		//если есть привязанные компы
		if (is_array($techs=$this->techs_ids)) {
			//если среди привязанных компов есть нужный
			if (($key = array_search($tech_id, $techs)) !== false) {
				//отрываем комп
				unset($techs[$key]);
				$this->techs_ids=$techs;
				//сохраняем изменения
				$this->save();
			}
		}

		$this->deleteIfEmpty();
	}

	/**
	 * Отвязать ОС от этого IP и удалить IP если к нему более ничего не привязано
	 * @param $ace_id
	 * @throws Throwable
	 * @throws StaleObjectException
	 */
	public function detachAce($ace_id)
	{
		//если есть привязанные ACE
		if (is_array($aces=$this->aces_ids)) {
			//если среди привязанных ACE есть нужный
			if (($key = array_search($ace_id, $aces)) !== false) {
				//отрываем ACE
				unset($aces[$key]);
				$this->aces_ids=$aces;
				//сохраняем изменения
				$this->save();
			}
		}

		$this->deleteIfEmpty();
	}

	/**
	 * Отвязать DNS-имя от этого IP и удалить IP если к нему более ничего не привязано
	 * @param $dns_name_id
	 * @throws Throwable
	 * @throws StaleObjectException
	 */
	public function detachDnsName($dns_name_id)
	{
		if (is_array($names=$this->dns_names_ids)) {
			if (($key = array_search($dns_name_id, $names)) !== false) {
				unset($names[$key]);
				$this->dns_names_ids=$names;
				$this->save();
			}
		}

		$this->deleteIfEmpty();
	}

	/**
	 * Удаляет IP если к нему ничего не привязано и нет комментария
	 * @throws Throwable
	 * @throws StaleObjectException
	 */
	public function deleteIfEmpty()
	{
		//если к IP ничего не привязано
		if (
			(
				!is_array($this->comps)	//у него нет привязанных компов
				||						//или
				count($this->comps)==0	//привязан только один
			) && (						//и
				!is_array($this->techs)	//у него нет привязанного оборудования
				||						//или
				count($this->techs)==0	//привязано 0
			) && (						//и
				!is_array($this->aces)	//у него нет привязанных ACEs
				||						//или
				count($this->aces)==0	//привязано 0
			) && (						//и
				!is_array($this->users)	//у него нет привязанных пользователей (VPN адреса)
				||						//или
				count($this->users)==0	//привязано 0
			) && (						//и
				!is_array($this->acls)	//у него нет привязанных ACLs
				||						//или
				count($this->acls)==0	//привязано 0
			) && (						//и
				!is_array($this->dnsNames)	//на него не указывают DNS-имена
				||							//или
				count($this->dnsNames)==0	//указывает 0
			) && (						//и
				empty($this->name)		//имени нет
			) && (						//и
				empty($this->comment)	//комментария нет
			)
		) {
			//можно удалять этот IP
			$this->delete();
		}
	}

	/**
	 * @inheritdoc
	 */
	public function beforeSave($insert)
	{
		if (parent::beforeSave($insert)) {
			if (strpos($this->text_addr,'/')!==false) {
				$tokens=explode('/',$this->text_addr);
				$addr=$tokens[0];
				$mask=$tokens[1];
			} else {
				$addr=$this->text_addr;
				$mask=null;
			}
			$ip4=new PhpIP\IPv4($addr);
			$this->addr=$ip4->numeric();
			$this->mask=$mask;
			$this->text_addr=$ip4->humanReadable();
			if (!is_null($mask)) $this->text_addr.='/'.$mask;

			if (is_object($network=$this->findNetwork()))
				$this->networks_id=$network->id;
			else
				$this->networks_id=null;

			return true;

		}
		return false;
	}

	/**
	 * Ищет ID по адресу. если не находит и можно создать, то создает
	 * @param              $addr
	 * @param bool|integer $mask
	 * @param bool         $create
	 * @return int|null
	 */
	public static function fetchByAddr($addr,$mask=null,$create=true) {
		//если не находим такого адреса
		if (is_null($item=static::findOne(['addr'=>$addr]))) {
			if ($create) {
				$item=new NetIps();
				$item->addr=$addr;
				$item->text_addr=long2ip($addr);
				if (!is_null($mask)) $item->text_addr.='/'.$mask;
				$item->save();
			} else return null;
		}
		return $item->id;
	}

	/**
	 * Ищет ID по адресу. если не находит и можно создать, то создает
	 * @param              $addr
	 * @param bool         $create
	 * @return int|null
	 */
	public static function fetchByTextAddr($addr,$create=true) {
		//если не находим такого адреса
		if (is_null(
			$item=static::findOne([
				'addr'=>ip2long(static::removeMask($addr))
			])
		)) {
			if ($create) {
				$item=new NetIps();
				$item->text_addr=$addr;
				$item->save();
			} else return null;
		}
		return $item->id;
	}


	/**
	 * Имея текстовый список IP возвращает ids объектов IP адресов
	 * @param      $text
	 * @param bool $skipNetMasks
	 * @return int[]
	 */
	public static function fetchIpIds($text,$skipNetMasks=false) {
		if (!$text) return [];
		if (!count($items=explode("\n",$text))) return[];
		$ids=[];
		foreach ($items as $item) {
			$item=trim($item);
			if (strlen($item)) {
				if (strpos($item,'/')===false || !$skipNetMasks)
					$ids[]=NetIps::fetchByTextAddr($item);
			}
		}
		return $ids;
	}

	public static function removeMask($text_addr)
	{
		if ($slash=strpos($text_addr,'/')) {
			return substr($text_addr,0,$slash);
		}
		return $text_addr;
	}

	/**
	 * Отфильтровываем ненужные адреса из диапазонов
	 * loopback - 127.0.0.0/8
	 * APIPA - 169.254.0.0/16
	 * А также ошибочные
	 * @param string $text_addr
	 * @return bool
	 */
	public static function filterLocal(string $text_addr) {
		if (!strlen(trim($text_addr))) return false;
		//Если сети loopback & apipa не инициированы - инициализируем
		if (is_null(static::$loopbackNet)) static::$loopbackNet=new PhpIP\IPv4Block('127.0.0.0/8');
		if (is_null(static::$apipaNet)) static::$apipaNet=new PhpIP\IPv4Block('169.254.0.0/16');

		//проверяем вхождение
		try {
			$ip=new PhpIP\IPv4(static::removeMask($text_addr));
		} /** @noinspection PhpRedundantCatchClauseInspection */ catch (Exception $e) {
			return false;
		}

		if (static::$loopbackNet->containsIP($ip)) return false;
		if (static::$apipaNet->containsIP($ip)) return false;
		return true;
	}

	/** В списке скрываем адреса архивных сетей. Адрес без сети остаётся действующим. */
	public static function applyActiveScope(ActiveQuery $query): void
	{
		// Не присоединяем справочник сетей ради одного признака.
		$archived=Networks::find()->select('id')->where(['archived'=>1]);
		$query->andWhere(['or',['net_ips.networks_id'=>null],['not in','net_ips.networks_id',$archived]]);
	}

	public function getArchived() {
		//archived дергается на каждый IP в списках: сеть из общего кэша справочника
		$network=$this->isRelationPopulated('network')?
			$this->network:
			($this->networks_id?Networks::getLoadedItem($this->networks_id,true):null);
		if (is_object($network)) return $network->archived;
		return false;
	}

	/**
	 * Фильтрует ввод "список IP по одному в строку"
	 * удаляет некорректные значения
	 * @param $value
	 * @return string
	 */
	public static function filterInput($value) {
		if (count($items=explode("\n",$value??''))) {
			$validator = new IpValidator();
			$validator->subnet = null;
			$validator->ipv6 = false;
			$error=null;
			$newValue=[];
			foreach ($items as $item) if (
				$validator->validate(trim($item), $error)
				&&
				NetIps::filterLocal(trim($item))
			) $newValue[]=trim($item);
			return implode("\n",$newValue);
		}
		return '';
	}

	/**
	 * проверяет что все строки текстового атрибута $attribute это валидные IP адреса
	 * @param $model
	 * @param $attribute
	 */
	public static function validateInput(&$model,$attribute) {
		$items=explode("\n",$model->$attribute);
		$ipValidator = new IpValidator(['ipv6'=>false,'subnet'=>null]);
		$error=null;
		foreach ($items as $item) if (strlen(trim($item))) {
			if (!$ipValidator->validate(trim($item), $error)) {
				$model->addError($attribute, $error.' : '.$item);
				//return; // stop on first error
			}
		}
	}

	public static function ipList2long(?string $list) {
		if (is_null($list) || !strlen(trim($list))) return [];
		$ips=explode("\n",$list);
		$longs=[];
		foreach ($ips as $ip) $longs[]=ip2long($ip);
		return $longs;
	}

	/**
	 * @return PhpIP\IPv4
	 */
	private function IPv4()
	{
		if (isset($this->attrsCache['IPv4'])) return $this->attrsCache['IPv4'];
		return $this->attrsCache['IPv4']=PhpIP\IPv4::create($this->text_addr);
	}

	public function isIn(Networks $network) {
		return $this->IPv4()->isIn($network->IPv4Block());
	}

	/**
	 * Возвращает список всех элементов
	 * @return array|mixed|null
	 */
    public static function fetchNames(){
        $list= static::find()
            //->joinWith('some_join')
            //->select(['id','name'])
			->orderBy(['addr'=>SORT_ASC])
            ->all();
        return ArrayHelper::map($list, 'id', 'sname');
    }
}
