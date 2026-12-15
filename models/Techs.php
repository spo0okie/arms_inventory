<?php

namespace app\models;

use app\helpers\ArrayHelper;
use app\helpers\MacsHelper;
use app\helpers\PortsHelper;
use app\helpers\QueryHelper;
use app\models\base\ArmsModel;
use app\models\traits\AclsFieldTrait;
use app\models\traits\TechsModelCalcFieldsTrait;
use app\models\traits\UnsatisfiedMaintenanceFieldTrait;
use app\types\TextType;
use voskobovich\linker\LinkerBehavior;
use Yii;
use yii\db\ActiveQuery;

/**
 * This is the model class for table "techs".
 *
 * @property int $id Идентификатор
 * @property int $domain_id Домен
 * @property string $hostname Имя
 * @property string $num Инвентарный номер
 * @property string $name
 * @property string $sname
 * @property string $inv_num Бухгалтерский инвентарный номер
 * @property int $comp_id Основная ОС рабочего места
 * @property int $model_id Модель оборудования
 * @property string $sn Серийный номер
 * @property string $uid Доп идентификатор
 * @property string $hw Аппаратное обеспечение
 * @property string $mac MAC адрес
 * @property string $specs Тех. спецификация
 * @property string $installed_pos Позиция установки в корзину/шкаф морды устройства
 * @property string $installed_pos_end Позиция установки в корзину/шкаф задницы устройства
 * @property string $comment Комментарий
 * @property string $updated_at Время изменения
 * @property string $stateName Статус
 * @property string $history история
 * @property string $ip IP адрес
 * @property string $formattedMac MAC адрес с двоеточиями
 * @property string $url Ссылка
 * @property string $commentLabel название поля комментарий (для этой модели)
 * @property string $servicesNames имена связанных сервисов (нужно для сортировки внутри arrDataProvider)
 *
 * @property int $arms_id Рабочее место
 * @property int $installed_id Куда вставлено (в другое оборудование)
 * @property int $state_id Состояние
 * @property int $places_id Помещение
 * @property int $user_id Пользователь
 * @property int $responsible_id Ответственный
 * @property int $head_id Руководитель отдела
 * @property int $it_staff_id Сотрудник ИТ
 * @property int $departments_id Подразделение
 * @property int $armTechsCount Количество техники в арм
 * @property boolean $isComputer является компьютером (исходя из модели оборудования)
 * @property boolean $isVoipPhone является телефоном (исходя из модели оборудования)
 * @property boolean $isUps является UPS (исходя из модели оборудования)
 * @property boolean $isMonitor является монитором (исходя из модели оборудования)
 * @property boolean $archived Списано
 * @property boolean $full_length Вся глубина корзины
 * @property boolean $installed_back Установлено с обратной стороны
 * @property array $contracts_ids Список документов
 * @property array $net_ips_ids Список IP
 * @property string $ports_override Порты фактически
 * @property bool $rename_ports Переименовать заведённые порты по позициям (виртуальный, форма)
 * @property array $portsTemplate Объявленные порты устройства (оверрайд либо модель)
 * @property array $portsList
 * @property array $ddPortsList
 *
 * @property Users $head
 * @property Users $admResponsible
 * @property Users $responsible
 * @property Users $servicesResponsible ответственный за оборудование без учета ответственных за инфраструктуру в сервисаах
 * @property Users $user
 * @property Users $itStaff
 *
 * @property Places $place
 * @property Places $effectivePlace
 * @property Places $origPlace
 * @property Domains $domain
 * @property Comps $comp
 * @property Comps $hwComp
 * @property Comps[] $comps
 * @property Comps[] $sortedComps
 * @property Comps[] $hwComps
 * @property Comps[] $vmComps
 *
 * @property Ports[] $ports
 * @property Ports[] $linkedPorts
 *
 * @property TechStates $state
 *
 * @property Techs $arm
 * @property Techs $installation
 * @property Techs[] $installedTechs
 * @property Techs[] $armTechs
 * @property Techs[] $voipPhones
 * @property Techs[] $ups
 * @property Techs[] $monitors
 * @property integer $monitorsCount
 * @property integer $upsCount
 * @property integer $voipPhonesCount
 * @property Departments $department
 *
 * @property TechModels $model
 * @property TechTypes $type
 * @property Contracts[] $contracts
 * @property Services[] $services
 * @property Services[] $compsServices
 * @property Services   $managementService
 * @property LicItems[] $licItems
 * @property LicKeys[] $licKeys
 * @property LicGroups[] $licGroups
 * @property MaterialsUsages[] $materialsUsages
 * @property NetIps[] $netIps
 * @property Segments[] $segments
 * @property Acls[] $acls
 *
 * @property int $scans_id Картинка - предпросмотр
 * @property Scans[] $scans
 * @property Scans $preview
 * @property HwList $hwList
 * @property MaintenanceReqs[] $maintenanceReqs
 * @property MaintenanceReqs[] $effectiveMaintenanceReqs
 * @property MaintenanceJobs[] $maintenanceJobs
 */

class Techs extends ArmsModel
{
	use TechsModelCalcFieldsTrait,AclsFieldTrait,UnsatisfiedMaintenanceFieldTrait;	//различные вычисляемые поля

	public $renderedInFrontRack=[];	//позиции в передней корзине где уже отрендерилось
	public $renderedInBackRack=[];	//то же самое в задней корзине

	//уникальные/индивидуальные атрибуты экземпляра в копию «по образцу» не переносятся
	//(инвентарные/серийные номера, сетевая идентичность)
	public $dontCopyAttrs=['num','inv_num','sn','uid','ip','mac','hostname'];

	/**
	 * @var bool при смене объявления портов переименовать заведённые строки по
	 * позициям ({@see renamePortsByPosition()}). Не атрибут БД: это решение на
	 * один save(), и принимает его человек в форме. По умолчанию НЕТ: если в
	 * начало списка добавили CON-порт, сдвиг переименований зацепил бы на
	 * него связи первого порта
	 */
	public $rename_ports = false;

	public static $title='Оборудование';
	public static $titles='Оборудование';
	public static $armsTitle='АРМ';
	public static $armsTitles='АРМы';

	public static function modelDescription(): string
	{
		return 'Единицы оборудования: серверы, АРМ, сетевые устройства, периферия. '
			.'Учитываются модель, серийный/инвентарный номера, размещение, состояние '
			.'и связи с ОС, пользователями и документами.';
	}

	private static $defaultPrefixFormat=['place','org','type'];	//порядок префиксов для инвентарного номера
	private static $defaultNumStrPad=[9,6,4];	//количество знаков в цифровой части номера в зависимости от количества токенов префикса
	private static $defaultNumMaxLen=15;	//максимальная длина инвентарного номера (если получится уложиться убирая нули в числовой части)

	private static $armInheritance=[		//поля, которые наследуются у оборудования подключенного к АРМ
		'places_id','user_id','it_staff_id','head_id','responsible_id','departments_id',
	];
	private static $installInheritance=[	//поля, которые наследуются у оборудования установленного в другое
		'places_id',
	];
	//private $state_cache=null;
	private $type_cache=null;
	private $hwList_obj=null;
	private $ups_cache=null;
	private $monitors_cache=null;
	private $hwComp_cache=null;  //тот комп с которого вытаскивать железо (если основная ОС - виртуальная)
	private $hwComps_cache=null; //для методов вытащить только поставленные на железо
	private $vmComps_cache=null; //и виртуальные ОС пригодится кэш (наверно)
	private $compsServices_cache=null;

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'techs';
    }

	/** В поиске и во вкладках скрываем оборудование в архивном состоянии. Без состояния оно остаётся видимым. */
	public static function applyActiveScope(ActiveQuery $query): void
	{
		$query->joinWith(['state'],false)->andWhere(['or',
			['tech_states.archived'=>0],
			['tech_states.archived'=>null],
		]);
	}

	public $linksSchema=[
		'contracts_ids' => 			[Contracts::class,'techs_ids'],
		'services_ids' => 			[Services::class,'techs_ids'],
		'lic_items_ids' =>			[LicItems::class,'techs_ids'],
		'lic_keys_ids' =>			[LicKeys::class,'techs_ids'],
		'lic_groups_ids' =>			[LicGroups::class,'techs_ids'],
		'maintenance_reqs_ids' =>	[MaintenanceReqs::class,'techs_ids'],
		'maintenance_jobs_ids' =>	[MaintenanceJobs::class,'techs_ids'],
		'net_ips_ids' =>			[NetIps::class,'techs_ids'],
		'acls_ids' =>				[Acls::class,'techs_id'],
		'ports_ids' =>				[Ports::class,'techs_id'],

		'materials_usages_ids' => 	[MaterialsUsages::class,'techs_id'],
		'domain_id'=>				Domains::class,

		'model_id' =>				[TechModels::class,'loader'=>'model'],
		'arms_id' =>				[Techs::class,'arm_techs_ids'],
		'installed_id' =>			[Techs::class,'installed_techs_ids','loader'=>'installation'],

		'places_id' =>				[Places::class,'techs_ids'],

		'user_id' =>				[Users::class,'techs_ids'],
		'head_id' =>				[Users::class,'head_techs_ids'],
		'responsible_id' =>			[Users::class,'responsible_techs_ids','loader'=>'admResponsible'],
		'it_staff_id' =>			[Users::class,'it_techs_ids'],
		'management_service_id' =>	[Services::class,'techs_ids'],

		'state_id' =>				TechStates::class,
		'scans_id' =>				Scans::class,
		'departments_id' =>			Departments::class,
		'comp_id' =>				Comps::class,

		'partners_id' =>			Partners::class,
	];

    public function extraFields()
	{
		return array_merge(parent::extraFields(),[
			'archived',
			'backupReqs',
			'backupReqsCount',
			'effectiveUser',
			'fqdn',
			'manufacturer',
			'responsible',
			'servicesResponsible',
			'servicesSupportTeam',
			'site',
			'stateName',
			'supportTeam',
			'type',
			'unsatisfiedBackupReqsCount'
		]);
	}


	/**
	 * {@inheritdoc}
	 */
	public function attributeData()
	{
		return ArrayHelper::recursiveOverride(parent::attributeData(),[
			//read-only вычисляемые ссылки (категория C): только вывод
			'effectiveUser' => ['ref'=>\app\models\Users::class],
			'manufacturer' => ['ref'=>\app\models\Manufacturers::class],
			'type' => ['ref'=>\app\models\TechTypes::class],
			'site' => ['ref'=>\app\models\Places::class],
			'servicesResponsible' => ['ref'=>\app\models\Users::class],
			'responsible' => [
				'Ответственный',
				'hint' => 'Кто отвечает за обслуживание этого оборудования: ответственный сервиса, '
					.'в работе которого оборудование участвует, либо закреплённый ИТ-сотрудник',
				'ref'=>\app\models\Users::class,
			],
			'supportTeam' => [
				'Поддержка',
				'hint' => 'Команда поддержки: ответственные и поддержка сервисов, '
					.'в работе которых участвует это оборудование',
				'ref'=>\app\models\Users::class, 'refMulti'=>true,
			],
			'servicesSupportTeam' => ['ref'=>\app\models\Users::class, 'refMulti'=>true],
			'forwardsIn' => [
				'Доступен снаружи',
				'hint'=>'Пробросы на этот узел и его адреса: записи доступа с типом «проброс», '
					.'где субъект — адрес входа (белый IP), а ресурс — узел или его адрес.<br>'
					.'Заводятся как обычный доступ к узлу с типом доступа, помеченным «Проброс (форвард)»',
				'ref'=>\app\models\Aces::class, 'refMulti'=>true,
			],
			'backupReqs' => ['ref'=>\app\models\MaintenanceReqs::class, 'refMulti'=>true],
			//admResponsible - загрузчик responsible_id ("Адм.Ответственный"); ранее алиас
			//указывал на 'responsible' (ответственный техобслуживания) - это другое поле
			'admResponsible'=>['alias'=>'responsible_id'],
			'arms_id' => [
				'Рабочее место',
				'hint' => 'Рабочее место, к которому прикреплено оборудование',
				'placeholder' => 'Не входит в состав АРМ, используется самостоятельно',
				'typeClass'=>\app\types\LinkType::class,
			],
			'attach' => ['Связи','typeClass'=>\app\types\LinkType::class],
			'comp_hw' => [
				'label'=>'Комплектация',
				'indexHint' => 'Строка оборудования обнаруженного <b>в основной ОС</b><br>'.
					'Чтобы увидеть оборудование в отформатированном виде - наведите мышку на строку',
				'typeClass'=>\app\types\JsonType::class,
				'join'=>['comp'],
			],
			'comp_id' => [
				'label'=>'Основная ОС',
				'indexLabel'=>'ОС',
				'hint' => 'Какую ОС отображать в паспорте',
				'indexHint' => 'Поиск ведется <b>только по основной</b> операционной системе.<br>'.
					'Найти АРМ по неосновной ОС можно через Компьютеры->ОС',
				'typeClass'=>\app\types\LinkType::class,
				'join'=>['comp'],
			],
			'comp_updated_at' => [
				'label'=>'Дата обн. ОС',
				'indexHint' => 'Когда в последний раз обновлялась ОС привязанная к оборудованию',
				'type'=>'date',
				'typeClass'=>\app\types\DatetimeType::class,
				'join'=>['comp'],
			],
			'comment' => [
				'Примечание',
				'hint' => 'Краткое пояснение по этому оборудованию.<br>'
					.'Выводится при наведении на статус оборудования в карте рабочих мест.<br>'
					.'У некоторых категорий оборудования поле заменяется (например, '
					.'для телефонов — на «номер телефона»)',
				'typeClass'=>\app\types\TextType::class,
			],
			'contracts_ids' => [
				'Связанные документы',
				'hint' => 'Счета, накладные, фотографии серийных номеров и т.п.<br>'
					.'Сюда привязывается документ-основание приходования; '
					.'акты на ремонт также прикрепляются сюда',
				'placeholder' => 'Выберите документы о поступлении этого оборудования',
				'typeClass'=>\app\types\LinkType::class,
			],
			'departments_id' => [
				'label'=>'Подразделение',
				'hint' => 'Закрепить оборудование/АРМ за подразделением.<br><i>'.Departments::$hint.'</i>',
				'indexHint' => 'Подразделение, за которым закреплено.<br><i>'
					.Departments::$hint.
					'</i>',
				'placeholder' => 'Выберите подразделение',
				'typeClass'=>\app\types\LinkType::class,
				'join'=>['department'],
			],
			'domain_id' => [
				'Домен',
				'hint'=>'Домен, к которому относится оборудование',
				'typeClass'=>\app\types\LinkType::class,
			],
			'lic_groups_ids' => [
				LicGroups::$titles,
				'hint'=>'Типы лицензий, привязанные к этому оборудованию/АРМ',
			],
			'lic_items_ids' => [
				LicItems::$titles,
				'hint'=>'Закупки лицензий, привязанные к этому оборудованию/АРМ',
			],
			'lic_keys_ids' => [
				LicKeys::$titles,
				'hint'=>'Лицензионные ключи, привязанные к этому оборудованию/АРМ',
			],
			'scans_id' => [
				'Сканы',
				'hint'=>'Сканы документов, прикреплённые к этому оборудованию',
			],
			'effectiveMaintenanceReqs'=>[
				MaintenanceReqs::$titles,
				'indexHint'=>'Какие предъявлены требования по обслуживанию.'.
					'<br>Как распространенные с сервисов, так и заданные явно. '.
					'<br>Избыточно предъявленные требования помечаются как "архивные"',
				'typeClass'=>\app\types\LinkType::class,
				'join'=>['maintenanceReqs','services.maintenanceReqs','maintenanceJobs'],
			],
			'full_length'=>[
				'Полноразмерный модуль',
				'hint'=>'Устройство занимает всю глубину корзины/шкафа.<br>'.
					'В случае двусторонней корзины будет считаться что занимает обе стороны',
				'typeClass'=>\app\types\BooleanType::class,
			],
			'head_id' => [
				'label'=>'Руководитель отдела',
				'hint' => 'Руководитель отдела сотрудника которому установлено.<br>'
					.'Выводится в паспорте АРМ',
				'placeholder' => 'Не закреплено за отделом',
				'typeClass'=>\app\types\LinkType::class,
			],
			'rename_ports' => [
				'Переименовать заведённые порты по позициям',
				'hint' => 'Порты, у которых уже есть связи или комментарии, получат новые '
					.'имена по своему месту в списке: второй порт останется вторым, как бы '
					.'он теперь ни назывался. Нужно, когда порты переименовали (были 1-48, '
					.'стали Gi0/1-48). НЕ нужно, когда список сдвинули — добавили в начало '
					.'CON или Management: тогда связи первого порта переехали бы на него',
			],
			'ports_override' => [
				'Переименованные порты',
				'hint' => 'Порты именно этого устройства, если они отличаются от портов его модели: '
					.'после стекирования Gi0/13 становится Gi2/0/13, на MikroTik порты '
					.'переименовывают руками.<br>'
					.'Строка = порт, порядок строк = порядок портов на корпусе; после имени '
					.'можно дописать комментарий («сгорел», «в патч-панель 3»).<br>'
					.'Пусто — действуют порты модели; заполнено — действует только этот список',
				'typeClass'=>\app\types\TextType::class,
			],
			'history' => [
				'Записная книжка',
				'hint' => 'Все важные и не очень заметки и примечания по жизненному циклу этого оборудования/АРМ',
				'typeClass'=>\app\types\TextType::class,
			],
			'hostname' => [
				'hostname',
				'hint' => 'Если устройство сетевое, то тут можно указать его hostname',
				'type' => 'string',
				'typeClass'=>\app\types\HostnameType::class,
			],
			'hw' => [
				'Закрепленное оборудование',
				'hint' => 'В UI и форме в явном виде отсутствует. '
					.'Используется в АРМ для закрепления списка комплектующих в паспорте',
				'type' => 'text',
				'typeClass'=>\app\types\TextType::class,
			],
			'id' => ['Идентификатор','typeClass'=>\app\types\IntegerType::class],
			'installed_back'=>[
				'Установлено с обратной стороны',
				'hint'=>'Устройство установлено с задней стенки. <br>'.
					'Либо в заднюю корзину либо в переднюю, но с обратной стороны',
				'typeClass'=>\app\types\BooleanType::class,
			],
			'installed_id'=>[
				'Установлено в',
				'hint'=>'Если это устройство установлено в другое, то нужно указать в какое'
					.'<br><i>(Для модульных сборок типа блейд сервер установлен в корзину, корзина в шкаф и т.п.)</i>',
				'placeholder' => 'Не является модулем для другого устройства',
				'typeClass'=>\app\types\LinkType::class,
			],
			//формат заполнения (диапазоны, примеры) подскажет RackUnitsType (inputHint)
			'installed_pos'=>[
				'Места установки',
				'hint'=>'Позиция этого устройства в корзине/шкафу:<br>'.
					'номера посадочных мест, которые занимает устройство<br>'.
					'(лицевая сторона, если позиции для обратной стороны отличаются)',
				'typeClass'=>\app\types\RackUnitsType::class,
			],
			'installed_pos_end'=>[
				'C обр. стороны',
				'hint'=>'Если обратная сторона устройства занимает другие позиции,<br>'.
					'то тут нужно указать номера посадочных мест для обратной стороны',
				'typeClass'=>\app\types\RackUnitsType::class,
			],
			'inv_num' => [
				'Бухг. номер',
				'hint' => 'Бухгалтерский инвентарный / номенклатурный номер.',
				'type'=>'string',
				'typeClass'=>\app\types\StringType::class,
			],
			'inv_sn' => [
				'label'=>'Бух/SN/Доп.',
				'indexHint' => 'Серийный, бухгалтерский инвентарный/номенклатурный, дополнительный номера через запятую<br>'.
					'Искать можно по всем номерам сразу',
				'type'=>'string',
				'typeClass'=>\app\types\StringType::class,
			],
			'ip' => [
				'IP адреса',
				//формат заполнения подскажет IpsType (inputHint)
				'hint' => 'IP адреса сетевых интерфейсов оборудования.<br>'
					.'В списках и поиске вместе с ними учитываются адреса привязанной ОС',
				'typeClass'=>\app\types\IpsType::class,
				'join'=>['netIps.network','comp.netIps.network'],
			],
			'it_staff_id' => [
				'Сотрудник службы ИТ',
				'indexLabel'=>'Сотрудник ИТ',
				'hint' => 'Сотрудник службы ИТ, который отвечает за обслуживание оборудования/рабочего места на месте установки',
				'indexHint'=> '{same}',
				'placeholder' => 'Отсутствует сопровождение оборудования на месте установки',
				'typeClass'=>\app\types\LinkType::class,
			],
			'lics' => [
				'Лицензии',
				'hint' => 'Все привязанные лицензии:<br>Типы лицензий, закупки, ключи',
				'indexHint' => '{same}',
				'typeClass'=>\app\types\LinkType::class,
				'join'=>['licItems.licGroup','licGroups','licKeys'],
			],
			'mac' => [
				'MAC адреса',
				//формат заполнения/поиска подскажет MacsType (inputHint/searchHint)
				'hint' => 'MAC адреса сетевых интерфейсов оборудования.<br>'
					.'В списках и поиске вместе с ними учитываются адреса привязанной ОС.<br>'
					.'Иконка поиска рядом с адресом ищет его среди оборудования, '
					.'среди ОС и на портах коммутаторов',
				'typeClass'=>\app\types\MacsType::class,
			],
			'management_service_id'=>[
				'Услуга сопровождения',
				'hint'=>'ИТ услуга в рамках которой сопровождается это оборудование/АРМ на месте установки (local management)',
				'placeholder' => 'Отсутствует сопровождение оборудования на месте установки',
			],
			'maintenance_jobs_ids'=>[
				MaintenanceJobs::$titles,
				'hint'=>'Какие операции регламентного обслуживания проводятся над этим оборудованием',
				'indexHint'=>'{same}',
				'placeholder' => 'Отсутствует',
				'join'=>['maintenanceJobs'],
			],
			'maintenanceJobs'=>['alias'=>'maintenance_jobs_ids'],
			'maintenance_reqs_ids'=>[
				MaintenanceReqs::$titles,
				'hint'=>'Какие предъявлены требования по обслуживанию этого оборудования '
					.'<br>Вообще эти требования должны предъявлять сервисы, работающие на '
					.'этом оборудовании, но можно задать их и явно.',
				'placeholder'=>function () {
					if (count($this->effectiveMaintenanceReqs)){
						return implode(', ',ArrayHelper::getArrayField($this->effectiveMaintenanceReqs,'name')).' (из сервисов)';
					}
					return 'Получать из сервисов (нет требований)';
				},
			],
			'materials_usages_ids' => 'Использованные материалы',
			'model' => ['alias'=>'model_id'],
			'model_id' => [
				'Модель оборудования',
				'hint' => 'Модель устанавливаемого оборудования / компьютера.<br>'.
					'Если нужная модель отсутствует в списке, то нужно сначала завести в ее в соотв. категории оборудования',
				'indexHint' => 'Модель системного блока / ноутбука / сервера<br>'.
					'Производитель в таблице не выводится, но при поиске учитывается',
				'join'=>['model.manufacturer','model.type'],
			],
			'num' => [
				'Инвентарный номер',
				'indexLabel'=>'Инв. номер',
				'hint' => 'Внутренний инвентарный номер в службе ИТ.<br/>'.
					'Заполняется автоматически на основании префиксов помещения, организации и оборудования<br/>'.
					'(нужно выбрать помещение и модель оборудования)<br/>'.
					'Вручную заполнять только если на то есть основания.',
				'indexHint' => 'Внутренний инвентарный номер в службе ИТ.',
				'type'=>'string',
				'typeClass'=>\app\types\InvNumType::class,
			],
			'partners_id' => [
				'Организация',
				'hint' => 'Организация в которую приобретено оборудование / компьютер.<br>'.
					'Если в инвентаризации сопровождаются несколько организаций и нужно разделять оборудование между ними',
				'indexHint' => '{same}',
				'join'=>['partner'],
			],
			'phone' => [
				'Телефон',
				'hint' => 'Телефон на рабочем месте',
				'indexHint' => '{same}',
				'typeClass' => \app\types\StringType::class,
			],
			'place'=>['alias'=>'places_id'],
			'places_id' => [
				'Помещение',
				'hint' => 'Помещение, куда установлено.<br>'
					.'Если оборудование надолго (больше пары дней) убыло в серверную/на склад — '
					.'указываем фактическое расположение, по возвращении перемещаем обратно',
				'indexHint' => '{same}',
				'placeholder' => 'Выберите помещение где находится оборудование',
				'join'=>['place'],
			],
			'responsible_id' => [
				'label'=>'Адм.Ответственный',
				'hint' => 'Административно ответственный. Указывается, если пользователю выдаются административные полномочия.<br/>'.
					'В таком случае ответственное лицо самостоятельно несет ответственность за любые нелегитимные действия этого АРМ/оборудования.<br />'.
					'Также в этом случае в паспорте появится дополнительный пункт, в котором ответственное лицо должно расписаться.',
				'placeholder' => 'Административные полномочия не переданы (сохранены за ИТ отделом)',
			],
			'services_ids' => [
				'Сервисы',
				'hint' => 'Работу каких сервисов обеспечивает это оборудование',
				'indexHint' => '{same}',
				'placeholder' => 'Не участвует в работе сервисов',
				'join'=>['services'],
			],
			'sn' => [
				'Серийный номер',
				'hint' => 'Серийный номер оборудования. Если явно нет, то MAC/IMEI/и т.п. чтобы можно было однозначно идентифицировать оборудование',
				'type'=>'string',
				'typeClass'=>\app\types\SerialNumberType::class,
			],
			'specs' => [
				'Тех. спецификация',
				'hint' => 'Спецификация оборудования в случае, если модель оборудования не полностью определяет комплектацию каждого отдельного экземпляра',
				'type' => 'text',
				'typeClass' => TextType::class,
			],
			'state' => ['Статус'],
			'state_id' => [
				'Состояние',
				'hint' => 'Состояние, в котором в данный момент находится оборудование '
					.'(сломан, в ремонте, на хранении и т.п.).<br>'
					.'Список доступных состояний настраивается (меню Оборудование → Состояния)',
				'searchHint' => 'Для фильтрации выберите только нужные статусы<br>'.
					'Можно выбрать несколько из выпадающего списка <br>'.
					'Позиции выбираются кликом',
				'join'=>['state.marker'],
			],
			'user' => ['alias'=>'user_id'],
			'user_dep' => [
				'Отдел',
				'hint' => 'Отдел в котором числится пользователь',
				'indexHint' => '{same}',
				'typeClass' => \app\types\StringType::class,
				'join'=>['user.orgStruct'],
			],
			'user_id' => [
				'Пользователь',
				'hint' => 'Сотрудник которому установлено',
				'indexHint' => '{same}',
				'placeholder' => 'Нет пользователя оборудования/АРМа',
				'join'=>['user'],
			],
			'user_position' => [
				'Должность',
				'hint' => 'Должность пользователя АРМ/оборудования',
				'indexHint' => '{same}',
				'typeClass' => \app\types\StringType::class,
				'join'=>['user'],
			],
			'uid' => [
				Yii::$app->params['techs.uidLabel']??'Доп. маркировка',
				'hint'=>Yii::$app->params['techs.uidHint']??'Какая-либо дополнительная маркировка нанесенная на оборудование<br>'
					.'(например сохранившаяся маркировка прежней организации, если она нанесена хорошо)',
			],
			'url' => [
				'Ссылки',
				//формат заполнения подскажет UrlsType (inputHint)
				'hint' => 'Ссылки на связанные страницы и ресурсы.<br>'
					.'Ссылка на http://&lt;IP устройства&gt; добавляется автоматически — '
					.'руками её вносить не нужно',
			],
		]);
	}



	/**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
			['hostname', 'filter', 'filter' => function ($value) {
        		if (!$value) return $value;
				return Domains::validateHostname($value,$this,'hostname');
			}],
			[['domain_id'], 'required', 'when' => function(){return (bool)$this->hostname;}],
			[['domain_id'], 'exist', 'skipOnError' => true, 'targetClass' => Domains::class, 'targetAttribute' => ['domain_id' => 'id']],
			[['domain_id', 'hostname'], 'unique', 'targetAttribute' => ['domain_id', 'hostname']],
            [['model_id'], 'required'],
			[['model_id', 'state_id', 'scans_id', 'departments_id','comp_id','domain_id'], 'integer'],
			[['installed_id', 'arms_id', 'places_id','partners_id'], 'integer'],
			[['user_id', 'responsible_id', 'head_id', 'it_staff_id','management_service_id'], 'integer'],
			[['installed_back','full_length'],'boolean'],

	        [['contracts_ids','lic_items_ids','lic_groups_ids','lic_keys_ids','maintenance_reqs_ids','maintenance_jobs_ids','services_ids'], 'each', 'rule'=>['integer']],

			[['url', 'comment','updated_at','history','hw','specs','external_links'], 'safe'],
			[['ports_override'], 'string'],
			[['rename_ports'], 'boolean'],
			[['inv_num', 'sn','installed_pos','installed_pos_end'], 'string', 'max' => 128],

			[['ip','mac'], 'string', 'max' => 768],
			['ip', function ($attribute) {
				NetIps::validateInput($this,$attribute);
			}],
			['ip', 'filter', 'filter' => function ($value) {
				return NetIps::filterInput($value);
			}],
			['mac', 'filter', 'filter' => function ($value) {
				return MacsHelper::fixList($value);
			}],
			[['num','uid'], 'string', 'max' => 16],
	        ['num', function ($attribute) {
        		$tokens=explode('-',$this->$attribute);
		        if (count($tokens)>4 || !strlen($tokens[0])) {

			        $this->addError($attribute, 'Инвентарный номер должен быть в формате "ПРЕФ1-[ПРЕФ2-][ПРЕФ3-]НОМЕР", где ПРЕФ1-N - префикс филиала/организации/оборудования, НОМЕР - целочисленный номер уникальный для этого набора префиксов.');
		        }
	        }],
	        ['num', 'filter', 'filter' => ['\app\models\Techs','formatInvNum']],
	        ['num', function ($attribute) {
		        $same=static::findOne([$attribute=>$this->$attribute]);
		        if (is_object($same)&&($same->id != $this->id)) {
			        $tok =explode('-',$this->$attribute);
			        if (count($tok)) unset($tok[count($tok)-1]);
			        $pref=implode('-',$tok);
			        $next=static::fetchNextNum($pref);
			        $this->addError($attribute, "Инвентарный номер {$this->$attribute} уже занят, следующий свободный номер с префиксом $pref - $next");
		        }
	        }],
			['num', 'required'],
			['sn', 'unique','targetAttribute'=>['sn','model_id'],'message'=>'Оборудование с этим серийным номером уже заведено'],
			['arms_id',function ($attribute){
				$this->validateRecursiveLink($attribute, $params=['getLink'=>'arm']);
			}],
			['installed_id',function ($attribute){
				$this->validateRecursiveLink($attribute, $params=['getLink'=>'installation']);
			}],
			[['arms_id','installed_id'],function ($attribute){
				$this->validateEffectiveChain($attribute);
			}],
        ];
    }

	/**
	 * Валидация совмещенной цепочки "установлено в"/"входит в АРМ" на отсутствие колец.
	 * validateRecursiveLink() проверяет каждое поле по отдельности и не ловит
	 * кросс-кольцо (A.installed_id=B при B.arms_id=A), а именно по совмещенной
	 * цепочке идет getEffectiveUser(): installation, а при её отсутствии arm.
	 * @param string $attribute атрибут, которому писать ошибку
	 */
	public function validateEffectiveChain($attribute)
	{
		if (empty($this->$attribute)) return;
		$visited=[];
		if ($this->id) $visited[$this->id]=true;
		//первый шаг из значений самой модели (могут быть еще не сохранены), дальше по БД
		$nextId=$this->installed_id?:$this->arms_id;
		while ($nextId) {
			if (isset($visited[$nextId])) {
				$this->addError($attribute,'Цепочка "установлено в"/"входит в АРМ" зацикливается: оборудование через эти связи возвращается само к себе');
				return;
			}
			$visited[$nextId]=true;
			$next=static::findOne($nextId);
			if (!is_object($next)) return;
			$nextId=$next->installed_id?:$next->arms_id;
		}
	}


	/**
	 * Возвращает массив размеров числовой части номера в зависимости от количества токенов
	 */
	public static function invNumStrPads() {
		return Yii::$app->params['techs.invNumStrPads']??static::$defaultNumStrPad;
	}

	public static function invNumMaxLen() {
		return Yii::$app->params['techs.invNumMaxLen']??static::$defaultNumMaxLen;
	}

	public static function invNumPrefixFormat() {
		return Yii::$app->params['techs.prefixFormat']??static::$defaultPrefixFormat;
	}

	/**
	 * Возвращает размер числовой части инв. номера в зависимости от количества токенов
	 * @param $tokens - количество токенов
	 * @return int
	 */
	public static function getNumStrPad($tokens) {
		$pads=static::invNumStrPads();
		return $pads[$tokens]??$pads[count($pads)-1];
	}

	public static function formatInvNum($value)
	{
		// выполняем определенные действия с переменной, возвращаем преобразованную переменную
		$tokens = explode('-', $value);
		//
		$num_str_pad = static::getNumStrPad(count($tokens)-1);

		$num = (int)$tokens[count($tokens) - 1];
		unset($tokens[count($tokens) - 1]);
		$prefix=implode('-', $tokens);
		$num_str_pad=min($num_str_pad,static::invNumMaxLen()-mb_strlen($prefix));
		$num = str_pad((string)$num, $num_str_pad, '0', STR_PAD_LEFT);
		return mb_strtoupper($prefix . '-' . $num);
	}



	/**
	 * Возвращает первый свободный инвентарный номер с заданным префиксом
	 * @param string $prefix текущий инв. номер
	 * @return integer номер следующей позиции
	 */
	public static function fetchNextNum(string $prefix) {
		//ищем запись с таким префиксом (сортируем по префиксу и выбираем один самый большой)
		$query=static::find()
			->where(['like','num',$prefix.'-%',false]);


		if (strpos($prefix,'-')===false) //если в переданном префиксе нет "-", то ищем записи в которых
			$query->andWhere('LOCATE("-",num,'.(mb_strlen($prefix)+2).')=0'); //после первого "-" второго уже нет
		//иначе он вместо чел-0000018 найдет чел-тел-0002 и все неправильно посчитает

		//$sql=$query->createCommand()->getRawSql();
		/** @var Techs $last */
		$last=$query
			->orderBy(['num'=>SORT_DESC])
			->one();

		if (is_object($last)) {
			$tokens = explode('-', $last->num);
			$subIndex = (int)$tokens[count($tokens)-1] + 1;
		} else $subIndex=1;
		//в зависимости от количество токенов в префиксе выбираем длину номерной части

		return static::formatInvNum($prefix.'-'.$subIndex);

	}

	/**
	 * Формирует префикс инвентарного номера оборудования на основании типа и места установки
	 * @param $model_id integer модель оборудования
	 * @param $place_id integer помещение
	 * @param $org_id integer организация
	 * @param $arm_id integer АРМ
	 * @param $installed_id integer Куда установлено
	 * @return string префикс инвентарного номера
	 */
	public static function genInvPrefix(int $model_id, int $place_id, int $org_id, int $arm_id, int $installed_id)
	{
		$tokens=[];

		foreach (static::invNumPrefixFormat() as $token) {
			switch ($token) {
				case 'place':
					$place=null;
					if ($installed_id) {
						//если есть АРМ - то место установки там где АРМ
						$arm= Techs::findOne($installed_id);
						if (is_object($arm)) $place=$arm->place;
					} elseif ($arm_id) {
						//если есть АРМ - то место установки там где АРМ
						$arm= Techs::findOne($arm_id);
						if (is_object($arm)) $place=$arm->place;
					} elseif ($place_id) {
						//иначе там где место установки
						$place= Places::findOne($place_id);
					}

					if (is_object($place)) {
						//если нашли место установки, то ищем там префикс
						$place_token=$place->prefTree;
						//если есть, то добавляем
						if (strlen($place_token)) $tokens[]=$place_token;
					}
					break;
				case 'org':
					/** @var Partners $org */
					$org= Partners::findOne($org_id);
					if (is_object($org)) {
						//если все ок то берем префикс типа оборудования
						$org_token=$org->prefix;
						//если он не пустой то добавляем
						if (strlen($org_token)) $tokens[]=$org_token;
					}
					break;
				case 'type':
					//ищем модель оборудования
					$model= TechModels::findOne($model_id);
					if (is_object($model)) {
						//если все ок то берем префикс типа оборудования
						$tech_token=$model->type->prefix;
						//если он не пустой то добавляем
						if (strlen($tech_token??'')) $tokens[]=$tech_token;
					}
					break;
			}
		}

		//или цепочка из префиксов или пусто
		return count($tokens)?implode('-',$tokens):'';
	}





	/**
	 * @return ActiveQuery
	 */
	public function getState()
	{
		//if (!is_null($this->state_cache)) return $this->state_cache;
		return $this->hasOne(TechStates::class, ['id' => 'state_id']);
	}

	public function getStateName()
	{
		//состояние из общего кэша справочника (в списках дергается на каждую строку)
		$state=$this->isRelationPopulated('state')?
			$this->state:
			($this->state_id?TechStates::getLoadedItem($this->state_id,true):null);
		if (is_object($state)) return $state->name;
		return '';
	}

	/**
	 * @return ActiveQuery
	 */
	public function getComp()
	{
		return $this->hasOne(Comps::class, ['id' => 'comp_id']);
	}

	/**
	 * @return ActiveQuery
	 */
	public function getPartner()
	{
		return $this->hasOne(Partners::class, ['id' => 'partners_id']);
	}

	/**
	 * Возвращает все ОС привязанные к этому АРМ
	 * @return ActiveQuery
	 */
	public function getComps()
	{
		return $this->hasMany(Comps::class, ['arm_id' => 'id'])
			->from(['arms_comps'=>Comps::tableName()])
			->orderBy([
				'arms_comps.ignore_hw'=>SORT_ASC,
				'arms_comps.name'=>SORT_ASC,
			]);
	}

	/**
	 * @return ActiveQuery
	 */
	public function getDomain()
	{
		return $this->hasOne(Domains::class, ['id' => 'domain_id']);
	}

	//возвращает список ОС таким образом, что та, на которую указывает сам АРМ будет первой
	public function getSortedComps()
	{
		$comps=$this->comps;
		if ($comps[0]->id!=$this->comp_id && is_object($this->comp)) {
			foreach ($comps as $idx=>$comp)
				if ($comp->id == $this->comp_id)
					unset($comps[$idx]);

			array_unshift($comps,$this->comp);
		}
		return $comps;
	}

	public function buildHwAndVms() {
		if (!is_null($this->hwComp_cache)) return;
		$this->hwComps_cache=[];
		$this->vmComps_cache=[];
		$this->hwComp_cache=$this->comp;
		if (count($this->comps)) foreach ($this->comps as $comp) {
			if ($comp->ignore_hw)
				$this->vmComps_cache[]=$comp;
			else {
				if (!is_object($this->hwComp_cache) || ($this->hwComp_cache->ignore_hw)) $this->hwComp_cache=$comp;
				$this->hwComps_cache[]=$comp;
			}
		}

	}


	/**
	 * Возвращает все не виртуальные ОС привязанные к этому АРМ
	 * @return ActiveQuery
	 */
	public function getHwComps()
	{
		$this->buildHwAndVms();
		return $this->hwComps_cache;
	}


	/**
	 * Возвращает тот комп, с которого снимать железо АРМ
	 * @return ActiveQuery
	 */
	public function getHwComp()
	{
		$this->buildHwAndVms();
		return $this->hwComp_cache;
	}


	/**
	 * Возвращает все виртуальные ОС привязанные к этому АРМ
	 * @return ActiveQuery
	 */
	public function getVmComps()
	{
		$this->buildHwAndVms();
		return $this->vmComps_cache;
	}

	/**
	 * Возвращает все оборудование в виде HwList
	 */
	public function getHwList()
	{
		if (!is_null($this->hwList_obj)) return $this->hwList_obj;
		$this->hwList_obj = new HwList();
		$this->hwList_obj->loadJSON($this->hw);
		if (is_object($this->hwComp))
			$this->hwList_obj->loadFound($this->hwComp->hwList);
		return $this->hwList_obj;
	}

	/**
	 * @return Services[]
	 */
	public function getCompsServices()
	{
		if (is_null($this->compsServices_cache)){
			$this->compsServices_cache=[];
			foreach ($this->comps as $comp) {
				foreach ($comp->services as $service)
					$this->compsServices_cache[$service->id]=$service;
			}
		}
		return $this->compsServices_cache;
	}



	/**
	 * Возвращает набор сканов в договоре
	 */
	public function getScans()
	{
		/** @var Scans $scans */
		$scans=Scans::find()->where(['techs_id' => $this->id ])->all();
		$scans_sorted=[];
		foreach ($scans as $scan) if($scan->id == $this->scans_id) $scans_sorted[]=$scan;
		foreach ($scans as $scan) if($scan->id != $this->scans_id) $scans_sorted[]=$scan;
		return $scans_sorted;
	}


	/**
	 * @return ActiveQuery
	 */
	public function getArmTechs()
	{
		return $this->hasMany(Techs::class, ['arms_id' => 'id'])->from(['arms_techs'=>Techs::tableName()]);
	}

	/**
	 * @return ActiveQuery
	 */
	public function getInstalledTechs()
	{
		return $this->hasMany(Techs::class, ['installed_id' => 'id'])->from(['arms_techs'=>Techs::tableName()]);
	}

	/**
	 * отфильтровать из переданного массива $models те, которые привязаны к этому АРМ
	 * @param Techs[] $models
	 * @return Techs[]
	 */
	public function filterArmTechs(array $models)
	{
		$filtered=[];
		foreach ($models as $model)
			if ($model->arms_id == $this->id)
				$filtered[]=$model;
		return $filtered;
	}



	/**
	 * @return Users|null|ActiveQuery
	 */
	public function getItStaff()
	{
		if (!\Yii::$app->params['techs.managementService.enable'])
			return $this->hasOne(Users::class, ['id' => 'it_staff_id']);

		if (!is_object($this->managementService)) return null;

		return $this->managementService->responsible;
	}

	/**
	 * @return ActiveQuery
	 */
	public function getHead()
	{
		return $this->hasOne(Users::class, ['id' => 'head_id']);
	}

	/**
	 * @return ActiveQuery
	 */
	public function getAdmResponsible()
	{
		return $this->hasOne(Users::class, ['id' => 'responsible_id']);
	}

	/**
	 * @return ActiveQuery
	 */
	public function getUser()
	{
		return $this->hasOne(Users::class, ['id' => 'user_id']);
	}

	/**
	 * @return ActiveQuery
	 */
	public function getPlace()
	{
		return $this->hasOne(Places::class, ['id' => 'places_id']);
	}

	/**
	 * @return Places
	 */
	public function getSite()
	{
		return is_object($this->place)?$this->place->top:null;
	}


	public function getManufacturer() {
		return is_object($this->model)?$this->model->manufacturer:null;
	}

	/**
	 * @return ActiveQuery
	 */
	public function getModel()
	{
		return $this->hasOne(TechModels::class, ['id' => 'model_id']);
	}


	/**
	 * @return ActiveQuery
	 */
	public function getAttachModel()
	{
		return $this->hasOne(TechModels::class, ['id' => 'model_id'])
			->from(['attached_tech_models'=>TechModels::tableName()]);

	}


	/**
	 * Возвращает набор документов
	 */
	public function getLicItems()
	{
		return $this->hasMany(LicItems::class, ['id' => 'lic_items_id'])
			->viaTable('{{%lic_items_in_arms}}', ['arms_id' => 'id']);
	}

	/**
	 * Возвращает набор документов
	 */
	public function getLicKeys()
	{
		return $this->hasMany(LicKeys::class, ['id' => 'lic_keys_id'])
			->viaTable('{{%lic_keys_in_arms}}', ['arms_id' => 'id']);
	}

	/**
	 * Возвращает набор документов
	 */
	public function getLicGroups()
	{
		return $this->hasMany(LicGroups::class, ['id' => 'lic_groups_id'])
			->viaTable('{{%lic_groups_in_arms}}', ['arms_id' => 'id']);
	}


	/**
	 * @return ActiveQuery
	 */
	public function getMaterialsUsages()
	{
		return $this->hasMany(MaterialsUsages::class, ['techs_id' => 'id']);
	}

	/**
	 * @return ActiveQuery
	 */
	public function getPorts()
	{
		return $this->hasMany(Ports::class, ['techs_id' => 'id']);
	}

	/**
	 * @return TechTypes
	 */
	public function getType()
	{
		if (!is_null($this->type_cache)) return $this->type_cache;
		return $this->type_cache=$this->model->type;
	}

	/**
	 * @return ActiveQuery
	 */
	public function getArm()
	{
		return $this->hasOne(Techs::class, ['id' => 'arms_id']);
	}

	public function getMaintenanceReqs()
	{
		return $this->hasMany(MaintenanceReqs::class, ['id' => 'reqs_id'])
			->viaTable('maintenance_reqs_in_techs', ['techs_id' => 'id']);
	}

	public function getMaintenanceJobs()
	{
		return $this->hasMany(MaintenanceJobs::class, ['id' => 'jobs_id'])
			->viaTable('maintenance_jobs_in_techs', ['techs_id' => 'id']);
	}



	/**
	 * @return ActiveQuery
	 */
	public function getInstallation()
	{
		return $this->hasOne(Techs::class, ['id' => 'installed_id']);
	}

	/**
	 * @return ActiveQuery
	 */
	public function getDepartment()
	{
		return $this->hasOne(Departments::class, ['id' => 'departments_id']);
	}


	/**
	 * Канонический вывод списка адресов: в каждой строке либо адрес
	 * AA:BB:CC:DD:EE:FF, либо диапазон «начало - конец» (issue #120).
	 *
	 * Разделители внутри адреса не важны, поэтому строка сначала вычищается до
	 * hex. Ровно 24 hex - это пара адресов (та же однозначность, что и в
	 * {@see \app\helpers\MacsHelper::fixList()}, где диапазон и хранится как
	 * «12hex-12hex»): склеивать их в один «адрес» из двенадцати октетов нельзя -
	 * получается строка, по которой не видно, что это два конца диапазона.
	 */
	public static function formatMacs($raw,$glue="\n") {

		$macs=explode("\n",$raw??'');
		$formatted=[];
		foreach ($macs as $mac) if ($mac) {
			$rawMac=preg_replace('/[^0-9A-F]/', '', mb_strtoupper($mac));
			if (!mb_strlen($rawMac)) continue;

			$formatted[]=mb_strlen($rawMac)===24
				?static::formatMac(mb_substr($rawMac,0,12)).' - '.static::formatMac(mb_substr($rawMac,12,12))
				:static::formatMac($rawMac);
		}

		return implode($glue,$formatted);
	}

	/** Один адрес (уже вычищенный до hex) октетами через двоеточие */
	protected static function formatMac($hex) {
		$macTokens=[];
		for ($i=0;$i<mb_strlen($hex);$i++){
			if (!isset($macTokens[(int)($i/2)])) $macTokens[(int)($i/2)]='';
			$macTokens[(int)($i/2)].=mb_substr($hex,$i,1);
		}
		return implode(':',$macTokens);
	}





	/**
	 * Возвращает IP адреса
	 */
	public function getNetIps()
	{
		return $this->hasMany(NetIps::class, ['id' => 'ips_id'])->from(['techs_ip'=>NetIps::tableName()])
			->viaTable('{{%ips_in_techs}}', ['techs_id' => 'id']);
	}


	public function getSegments() {
		$segments=[];
		foreach ($this->netIps as $ip)
			if (is_object($ip)){
				if (is_object($segment=$ip->segment))
					$segments[$segment->id]=$segment;
			}
		return $segments;
	}

	/**
	 * Возвращает набор документов
	 */
	public function getContracts()
	{
		return $this->hasMany(Contracts::class, ['id' => 'contracts_id'])
			->from(['techs_contracts'=>Contracts::tableName()])
			->viaTable('{{%contracts_in_techs}}', ['techs_id' => 'id']);
	}

	/**
	 * Возвращает сервисы
	 */
	public function getServices()
	{
		return $this->hasMany(Services::class, ['id' => 'service_id'])
			->viaTable('{{%techs_in_services}}', ['tech_id' => 'id']);
	}

	/**
	 * Возвращает сервис сопровождения оборудования
	 */
	public function getManagementService()
	{
		return $this->hasOne(Services::class, ['id' => 'management_service_id']);
	}

	//нужно только для сортировки моделей внутри ArrayDataProvider
	public function getServicesNames() {
		$names=ArrayHelper::getColumn($this->services,'name',false);
		sort($names);
		return implode('',$names);
	}

	/**
	 * @return ActiveQuery
	 */
	public function getAcls()
	{
		return $this->hasMany(Acls::class, ['techs_id' => 'id']);
	}

	/**
	 * Входящие пробросы: записи доступа с форвард-типом на этот узел или его адреса
	 * (docs/dev/access-chains.md, §3)
	 * @return Aces[]
	 */
	public function getForwardsIn()
	{
		if (isset($this->attrsCache['forwardsIn'])) return $this->attrsCache['forwardsIn'];
		if ($this->isNewRecord) return [];
		$ips=\yii\helpers\ArrayHelper::getColumn($this->netIps,'id');
		return $this->attrsCache['forwardsIn']=Aces::findForwardsTo([],[$this->id],$ips);
	}


	/**
	 * Возвращает массив портов (фактически объявленных или потенциально возможных исходя из модели оборудования)
	 */
	/**
	 * Объявленные порты устройства: [имя => комментарий] в порядке объявления.
	 *
	 * Пусто в ports_override - действует шаблон модели (обычный случай).
	 * Заполнен - действует ТОЛЬКО он: у устройства, которому перенумеровали порты
	 * (стек) или переименовали интерфейсы (MikroTik), модельные имена - фантомы,
	 * и показывать их рядом с настоящими нельзя.
	 */
	public function getPortsTemplate()
	{
		if (strlen(trim((string)$this->ports_override)))
			return PortsHelper::parseList($this->ports_override);

		return is_object($this->model) ? $this->model->portsList : [];
	}

	/**
	 * Переименовать заведённые порты вслед за переименованием объявленных.
	 *
	 * Порт в инвентаризации - это розетка, а не строка текста: за именем
	 * стоит кабель, который никуда не делся. Когда у устройства меняется
	 * НАЗВАНИЕ портов (стек перенумеровал Ge0/1 в Gi1/0/1, MikroTik переименовал
	 * интерфейсы), второй порт остаётся вторым, и записи должны переехать за
	 * своими позициями. Иначе они выпадают из объявленного списка и оседают
	 * в его хвосте - именно так порты и начинают идти вразнобой.
	 *
	 * Переименование делается напрямую в БД: это чистая смена ярлыка, и
	 * прогонять её через save() нельзя - порт без связи и без комментария
	 * удаляет там себя сам ({@see Ports::beforeSave()}).
	 *
	 * Столкновений имён не боимся: переименовываем в два прохода через
	 * временные имена, иначе Gi1/0/1 -> Gi1/0/2 упёрся бы в уникальность.
	 *
	 * @param array $oldNames объявленные имена ДО изменения, по порядку
	 * @param array $newNames объявленные имена ПОСЛЕ, по порядку
	 * @return array выполненные переименования [['from'=>..,'to'=>..], ...]
	 */
	public function renamePortsByPosition(array $oldNames, array $newNames): array
	{
		$oldNames = array_values($oldNames);
		$newNames = array_values($newNames);

		//позиция -> новое имя; хвост укоротившегося списка не трогаем: порт,
		//которого в объявлении больше нет, остаётся как есть - и виден в конце
		$map = [];
		foreach ($oldNames as $index => $old) {
			if (!isset($newNames[$index])) break;
			if ((string)$old !== (string)$newNames[$index]) $map[(string)$old] = (string)$newNames[$index];
		}
		if (!count($map)) return [];

		$renames = [];
		foreach (Ports::find()->where(['techs_id' => $this->id])->all() as $port) {
			if (!isset($map[(string)$port->name])) continue;
			$renames[] = ['id' => $port->id, 'from' => (string)$port->name,
				'to' => $map[(string)$port->name]];
		}
		if (!count($renames)) return [];

		foreach ($renames as $rename)
			Ports::updateAll(['name' => '~'.$rename['id']], ['id' => $rename['id']]);
		foreach ($renames as $rename)
			Ports::updateAll(['name' => $rename['to']], ['id' => $rename['id']]);

		$this->populateRelation('ports', []);   //список портов устарел
		unset($this->ports);
		return $renames;
	}

	public function getPortsList()
	{
		//Порты которые должны быть у этой модели оборудования
		$model_ports=[];

		//Порты которые объявлены в БД конкретно для этого устройства;
		//жадно тянем цепочку соединений: рендер каждого порта показывает
		//встречный порт и его оборудование - лениво это по 2-3 запроса на порт.
		//NB: linkTech (via('linkPort')) сюда добавлять нельзя: жадная загрузка
		//via('relation')-связи заново популирует linkPort СВЕЖИМИ экземплярами
		//(ActiveRelationTrait::populateRelation) и вложенный linkPort.tech теряется;
		//лечится порядком (via-связь первой), но полагаться на него хрупко -
		//см. docs/dev/queries.md#загрузка-связей
		if (!$this->isRelationPopulated('ports'))
			$this->populateRelation('ports',
				$this->getPorts()->with(['linkPort.tech','tech'])->all()
			);
		$custom_ports=$this->ports;
		if (!is_array($custom_ports)) $custom_ports=[];

		//если у устройства есть объявленный набор портов (свой либо модельный)
		if (count($template=$this->portsTemplate)) {
			//перебираем распарсеные порты
			foreach ($template as $port_name=>$port_comment) {
				//ищем есть ли порт-объект к этому порту
				$port_link=null;
				foreach ($custom_ports as $i=>$custom_port) if ($custom_port->name == $port_name) {
					$port_link=$custom_port;
					unset($custom_ports[$i]); //убираем обработанный порт из пула существующих для этого устройства
				}
				$model_ports[$port_name]=compact('port_name','port_comment','port_link');
			}
		}

		//если какие-то порты не ушли через список выше - добавляем их в конец.
		//Порядок объявления им взять неоткуда, поэтому сортируем по имени: по
		//порядку создания записей (Gi1/0/48 завели раньше Gi1/0/47) список
		//выглядит просто перепутанным
		usort($custom_ports, fn($one, $other) => strnatcasecmp($one->name, $other->name));
		foreach ($custom_ports as $port) {
			$model_ports[$port->name]=[
				'port_name'=>$port->name,
				'port_comment'=>$port->comment,
				'port_link'=>$port,
			];
		}

		return $model_ports;
	}

	public function getDdPortsList()
	{
		$out=[];
		foreach ($this->portsList as $name=>$port) {
			$out[]=[
				'id'=>is_object($port['port_link'])?$port['port_link']->id:"create:$name",
				'name'=>$name,
			];
		}
		return $out;
	}



	/**
	 * Имя для поиска
	 * @return string
	 */
	public function getSname()
	{
		if (is_object($this->comp)) {
			$tokens=[
				$this->num,
				$this->comp->name
			];
		} else {
			$tokens=[$this->name];
		}
		if (is_object($this->user)) $tokens[]=$this->user->shortName;
		if (!is_object($this->comp)) {

			$tokens[]='('.$this->type->name.' '.$this->model->getShortWithVendor().')';
			if (is_object($this->place)) $tokens[]=$this->place->fullName;
		}
		return implode(' / ',$tokens);
	}

	/**
	 * Проверяет установлено ли оборудование в модуль $unit
	 * installed_pos может иметь значение 1,2,7-8
	 * @param      $unit
	 * @param bool $front
	 * @return bool
	 */
	public function isInstalledAt($unit, bool $front=true) {
		if (!$this->full_length) {
			if (($front == $this->installed_back)) return false;
		}

		//если смотрим на задницу устройства и для нее другие позиции
		if ($front==$this->installed_back && $this->installed_pos_end)
			$intervals=explode(',',$this->installed_pos_end);
		else
			$intervals=explode(',',$this->installed_pos);

		foreach ($intervals as $interval) {
			if (strpos($interval,'-')!==false) {
				$limits=explode('-',$interval);
				if ($limits[0]<=$unit and $limits[1]>=$unit) return true;
			} elseif ($unit==$interval) return true;
		}
		return false;
	}

	public static function fetchNames(){
		$list= static::find()
			->joinWith(['model.type','place','user','comp','model.manufacturer'])
			//->select(['id','name'])
			->all();
		return \yii\helpers\ArrayHelper::map($list, 'id', 'sname');
	}

	public static function fetchArmNames(){
		$list= static::find()
			->joinWith(['model.type','place','user','comp'])
			->where(['tech_types.is_computer'=>true])
			->all();
		return \yii\helpers\ArrayHelper::map($list, 'id', 'sname');
	}

	/**
	 * @inheritdoc
	 */
	public function beforeSave($insert)
	{
		if (parent::beforeSave($insert)) {
			//fix: https://github.com/spo0okie/arms_inventory/issues/15
			//если привязаны к АРМ,
			if (is_object($this->arm)) {
				//то отвязываемся от собственных помещения и пользователя
				//и перепривязываемся к наследуемым
				foreach (static::$armInheritance as $attr) {
					$this->$attr = $this->arm->$attr;
				}
			}

			if (is_object($this->installation)) {
				$this->arms_id=null; //отвязываемся от АРМ (нельзя быть в составе АРМ и шкафа одновременно)
				//то отвязываемся от собственных помещения
				//и перепривязываемся к наследуемым
				foreach (static::$installInheritance as $attr) {
					$this->$attr = $this->installation->$attr;
				}
			}

			if (!is_null($this->hwList_obj)) {
				$this->hw=$this->hwList->onlySaved()->saveJSON();
			}

			$this->mac= MacsHelper::fixList($this->mac);

			//если ОС которая была назначена основной удалена или сменила АРМ
			if (!is_object($this->comp) || $this->comp->arm_id != $this->id)
				$this->comp_id = null; //удаляем основную ОС

			//если основной ОС нет, но есть привязанные, то выбираем первую из привязанных как основную
			if (is_null($this->comp_id) && is_array($comps=$this->comps) && count($comps)) {
				foreach ($comps as $comp) {
					$this->comp_id = $comp->id;
					break;
				}
			}

			/* взаимодействие с NetIPs */
			$this->net_ips_ids=NetIps::fetchIpIds($this->ip);

			//грузим старые значения записи
			$old=static::findOne($this->id);
			if (!is_null($old)) {
				//находим все IP адреса которые от этой ОС отвалились
				$removed = array_diff($old->net_ips_ids, $this->net_ips_ids);
				//если есть отвязанные от это ос адреса
				if (count($removed)) foreach ($removed as $id) {
					//если он есть в БД
					if (is_object($ip=NetIps::findOne($id))) $ip->detachTech($this->id);
				}
			}
			return true;
		}
		return false;
	}


	/**
	 * @inheritdoc
	 */
	public function beforeDelete()
	{
		if (!parent::beforeDelete()) {
			return false;
		}

		//отрываем IP от удаляемого компа
		foreach ($this->netIps as $ip) {
			$ip->detachTech($this->id);
		}

		return true;
	}

	public function afterSave($insert, $changedAttributes)
	{
		parent::afterSave($insert, $changedAttributes);

		//устройству переобъявили порты - заведённые строки переезжают за своими
		//позициями (см. renamePortsByPosition), если человек так решил
		if (!$insert && $this->rename_ports && array_key_exists('ports_override', $changedAttributes)) {
			$was = (string)$changedAttributes['ports_override'];
			$this->renamePortsByPosition(
				array_keys(strlen(trim($was))
					? PortsHelper::parseList($was)
					: (is_object($this->model) ? $this->model->portsList : [])),
				array_keys($this->portsTemplate)
			);
		}

		//если изменились поля которые наследуются для оборудования входящего в АРМ ($armInheritance)
		$updateArmInheritance=false;
		foreach (array_keys($changedAttributes) as $attr) {
			if (array_search($attr,static::$armInheritance)!==false) {
				$updateArmInheritance=true;
			}
		}

		//если изменились поля которые наследуются для оборудования установленного в другое оборудование ($installInheritance)
		$updateInstallInheritance=false;
		foreach (array_keys($changedAttributes) as $attr) {
			if (array_search($attr,static::$installInheritance)!==false) {
				$updateInstallInheritance=true;
			}
		}

		//если поля изменились - перебираем все входящие в АРМ экз. оборудования
		if ($updateArmInheritance) {
			foreach ($this->armTechs as $tech) {
				//и проставляем им наследуемые поля
				foreach (static::$armInheritance as $attr) {
					$tech->$attr = $this->$attr;
				}
				$tech->save();
			}
		}

		//если поля изменились - перебираем все входящие в АРМ экз. оборудования
		if ($updateInstallInheritance) {
			foreach ($this->installedTechs as $tech) {
				//и проставляем им наследуемые поля
				foreach (static::$installInheritance as $attr) {
					$tech->$attr = $this->$attr;
				}
				$tech->save();
			}
		}
	}


	//имя в списке оборудования и ОС сервиса (для сортировки)
	public function getInServicesName() {return mb_strtolower($this->model->nameWithVendor);}


}
