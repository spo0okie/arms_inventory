<?php

namespace app\models;

use Adldap\Models\Computer;
use app\helpers\ArrayHelper;
use app\models\base\ArmsModel;
use Yii;
use yii\base\InvalidConfigException;
use yii\bootstrap5\Html;
use yii\db\ActiveQuery;
use yii\db\Query;
use app\helpers\StringHelper;

/**
 * This is the model class for table "soft".
 *
 * @property int $id Идентификатор
 * @property int $manufacturers_id Разработчик
 * @property string $descr Описание
 * @property string $fullDescr Описание с производителем
 * @property string $comment Комментарий
 * @property string $items Основные элементы входящие в пакет ПО
 * @property string $additional Дополнительные элементы входящие в пакет ПО
 * @property string $created_at Время создания
 * @property array $softLists Массив объектов списков ПО, в которые включено ПО
 * @property array $softLists_ids Массив ID списков ПО, в которые включено ПО
 * @property array $comps_ids Массив ID компов, на которые закреплено ПО
 * @property-read SoftHits[] $installations Версии, обнаруженные на ОС
 * @property-read array $hits_ids Массив ID компов, на которые установлено ПО
 * @property array $lic_groups_ids Типы лицензий включающие данное ПО
 * @property int[] $parents_ids Продукты, в состав которых может входить компонент
 * @property bool $isFree входит в список бесплатного ПО
 * @property bool $isIgnored входит в список игнорируемого ПО
 *
 * @property Soft[] $comps Массив объектов компов, на которые ПО внесено в паспорт
 * @property Soft[] $hits Массив объектов компов, на которые установлено ПО
 * @property-read LicGroups[] $licGroups
 * @property-read ActiveQuery $licItems
 * @property Manufacturers $manufacturer
 * @property CompsRescanQueue $compRescans
 */
class Soft extends ArmsModel
{
	public static $title='ПО';
	public static $titles='ПО';

	public static function modelDescription(): string
	{
		return 'Программные продукты: распознаются в отпечатках софта операционных систем '
			.'по regexp-выражениям элементов пакета; связываются с лицензиями и списками ПО.';
	}

	private static $all_items=null;
	/** Маски для распознавания без создания ActiveRecord на весь справочник. */
	private static ?array $recognitionRows = null;
	private static $comps_in_soft=null;
	public static $disable_cache=false;
	public static $disable_rescan=false;
	private $doNotRescan=false;
	/** ОС, на которых после удаления продукта могут распознаться другие продукты. */
	private array $affectedHosts = [];
	public $add_item='';

	/** @inheritdoc  */
	protected static $syncableFields=[
		'descr',
		'comment',
		'notepad',
		'items',
		'additional',
		'updated_at',
		'updated_by',
		'links',
	];

	/** @inheritdoc */
	public static $syncableDirectLinks=['manufacturers_id'=>'Manufacturers'];

	/**
     * @inheritdoc
     */
    public static function tableName()
    {
        return 'soft';
    }

	/** Поля, которые REST API отдаёт по запросу expand. */
    public function extraFields()
	{
		return['name','parents_ids'];
	}

	public $linksSchema=[
		'parents_ids'=>[self::class, 'components_ids', 'loader'=>'parents', 'deletable'=>true],
		'components_ids'=>[self::class, 'parents_ids', 'loader'=>'components', 'deletable'=>true],
		'soft_lists_ids'=>[SoftLists::class, 'soft_ids'],
		'comps_ids'=>[Comps::class, 'soft_ids'],
		'lic_groups_ids'=>[LicGroups::class, 'soft_ids'],
		'manufacturers_id'=>[Manufacturers::class, 'soft_ids'],
		'scans_id'=>Scans::class,
	];

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
			['parents_ids', 'each', 'rule'=>['exist', 'targetClass'=>self::class, 'targetAttribute'=>'id']],
			['parents_ids', function ($attribute) {
				// До сохранения LinkerBehavior новые родители доступны только в данных формы.
				$this->validateRecursiveLink($attribute, [
					'getLink'=>'parents',
					'initialLink'=>self::findAll(['id'=>$this->parents_ids]),
				]);
			}],
            [['soft_lists_ids','comps_ids'], 'each', 'rule'=>['integer']],
            [['manufacturers_id', 'descr'], 'required'],
            [['manufacturers_id'], 'integer'],
            [['items','additional'], 'string'],
            [['created_at','add_item','links'], 'safe'],
			[['descr', 'comment'], 'string', 'max' => 255],
			[['notepad'], 'string'],
			[['descr', 'manufacturers_id'], 'unique', 'targetAttribute' => ['descr', 'manufacturers_id']],
            [['manufacturers_id'], 'exist', 'skipOnError' => true, 'targetClass' => Manufacturers::class, 'targetAttribute' => ['manufacturers_id' => 'id']],
        ];
    }

    /**
     * @inheritdoc
     */
    public function attributeData()
    {
        return array_merge(parent::attributeData(),[
			'parents_ids'=>[
				'Может входить в состав ПО',
				'hint'=>'Если на ОС обнаружен один из этих продуктов, компонент показывается в его составе.',
				'typeClass'=>\app\types\LinkType::class,
			],
			'components_ids'=>['Возможные компоненты', 'typeClass'=>\app\types\LinkType::class],
			'add_item'=>[
				'Добавить элемент',
				'hint' => 'В UI не используется. '
					.'Нужен для передачи новой строки в список regexp выражений в форме редактирования (_form)',
				'type' => 'string',
				'typeClass'=>\app\types\StringType::class,
			],
            'id' => ['Идентификатор','typeClass'=>\app\types\IntegerType::class],
			'manufacturers_id' => [
				'Разработчик',
				'hint'=>'Разработчик (вендор) этого программного продукта',
				'typeClass'=>\app\types\LinkType::class,
			],
            'descr' => [
				'Наименование',
				'hint'=>'Наименование программного продукта',
				'typeClass'=>\app\types\StringType::class,
			],
            'comment' => [
				'Краткое описание',
				'indexLabel'=>'Пояснение',
				'hint'=>'Назначение продукта и условия его лицензирования для организации.',
				'type'=>'string',
				'typeClass'=>\app\types\StringType::class,
			],
			'hits_ids'=>'Обнаружения установок',
			'links' => [
				'Ссылки',
				//формат заполнения подскажет UrlsType (inputHint)
				'hint'=>'Ссылки на сайт продукта, документацию и т.п.',
				'typeClass'=>\app\types\UrlsType::class,
			],
			'notepad' => [
				'Подробное описание',
				'type'=>'text',
				'hint'=>'Подробное описание по этому ПО:<ul>'
					.'<li>Отличия от своих аналогов</li>'
					.'<li>Детали ИТ отдела о применении этого ПО</li>'
					.'<li>Особенности распространения на ПК, пояснения</li>'
					.'<li>Известные проблемы</li>'
					.'<li>Прочие особенности</li>'
				.'</ul>',
				'typeClass'=>\app\types\TextType::class,
			],
            'items' => [
				'Основные элементы входящие в пакет ПО',
				'hint'=>'Regexp-выражения основных элементов пакета: по их совпадению '
					.'продукт распознаётся в отпечатке софта ОС',
				'classicHint'=>'<strong>Внимание!</strong> Элементы, составляющие пакет ПО, вносятся как regexp выражения. '
					.'Это означает что многие символы являются служебными и должны быть экранированы.<br />'
					.'Например <strong>\( \. \+</strong> и т.п. Более подробно читать '
					.html::a('тут','https://ru.wikipedia.org/wiki/%D0%A0%D0%B5%D0%B3%D1%83%D0%BB%D1%8F%D1%80%D0%BD%D1%8B%D0%B5_%D0%B2%D1%8B%D1%80%D0%B0%D0%B6%D0%B5%D0%BD%D0%B8%D1%8F')
			],
            'additional' => [
				'Дополнительные элементы входящие в пакет ПО',
				'hint'=>'Regexp-выражения дополнительных элементов: исключаются из списка ПО '
					.'вместе с основными, если основные найдены',
				'classicHint'=>'Если в списке ПО на компьютере обнаружатся основные компоненты продукта (те что выше), '
					.'то из него вместе с основными будут также исключены и дополнительные (те что ниже). '
					.'В дополнительные надо включать разделяемые между несколькими продуктами компоненты, '
					.'которые сами по себе полноценным продуктом не являются. '
					.'Например сервисы обновления.'
			],
	        'softLists_ids' => 'В списках ПО',
			'soft_lists_ids' => [
				'В списках ПО',
				'hint'=>'Списки (реестры) ПО, в которые входит этот продукт',
			],
			'comps_ids' => [
				'Обнаружено на ОС',
				'hint'=>'Операционные системы, на которых обнаружен этот продукт',
			],
	        'created_at' => 'Дата добавления',
			'hitsCount'=>[
				'Обнаружено',
				'indexHint'=>'Количество ОС в списке обнаружений, включая установки в составе другого продукта',
				'typeClass'=>\app\types\IntegerType::class,
			],
			'compsCount'=>[
				'Паспортов',
				'indexHint'=>'Количество внесений продукта в паспорта АРМ',
				'typeClass'=>\app\types\IntegerType::class,
			],
			'licGroupsCount'=>[
				'Типов лицензий',
				'indexHint'=>'Количество типов лицензий, включающих данное ПО',
				'typeClass'=>\app\types\IntegerType::class,
			],
			'licCount'=>[
				'Лицензий',
				'indexHint'=>'Количество лицензий, включающих данное ПО',
				'typeClass'=>\app\types\IntegerType::class,
			],
        ]);
    }

	/**
	 * Типы лицензий включающие данное ПО
	 * @return ActiveQuery
	 * @throws InvalidConfigException
	 */
    public function getLicGroups()
    {
		return $this->hasMany(LicGroups::class, ['id' => 'lics_id'])
			->viaTable('{{%soft_in_lics}}', ['soft_id' => 'id']);
    }

	/** Продукты, которые могут поглотить этот компонент. */
	public function getParents(): ActiveQuery
	{
		return $this->hasMany(self::class, ['id'=>'parent_id'])
			->viaTable('soft_components', ['component_id'=>'id']);
	}

	/** Компоненты, которые могут входить в этот продукт. */
	public function getComponents(): ActiveQuery
	{
		return $this->hasMany(self::class, ['id'=>'component_id'])
			->viaTable('soft_components', ['parent_id'=>'id']);
	}

	/**
	 * Количество типов лицензий включающих данное ПО
	 * @return int
	 */
	public function getLicGroupsCount() {
		return $this->loaderCount('licGroups') ?? count($this->licGroups);
	}

	/**
	 * Закупки лицензий этого ПО
	 * @return ActiveQuery
	 */
	public function getLicItems()
	{
		return $this->hasMany(LicItems::class, ['lic_group_id' => 'id'])
			->via('licGroups');
	}

	/**
	 * Количество лицензий данного ПО
	 * @return integer
	 */
	public function getLicCount() {
    	$count = 0;
    	foreach ($this->licItems as $item) {
        	$count += $item->count;
    	}
    	return $count;
	}

    /**
     * @return ActiveQuery
     */
    public function getManufacturer()
    {
        return $this->hasOne(Manufacturers::class, ['id' => 'manufacturers_id']);
    }


	public function getCompRescans() {
		return $this->hasmany(CompsRescanQueue::class, ['soft_id' => 'id']);
	}

    /**
     * @return string
     */
    public function getFullDescr()
    {
        return $this->manufacturer->name.' '.$this->descr;
    }


    /**
     * Возвращает набор списков, в которых находится ПО
     */
    public function getSoftLists()
    {
        return $this->hasMany(SoftLists::class, ['id' => 'list_id'])
            ->viaTable('{{%soft_in_lists}}', ['soft_id' => 'id']);
    }

	/**
	 * Возвращает набор компов, в которых закреплено ПО
	 */
	public function getComps()
	{
		return $this->hasMany(Comps::class, ['id' => 'comp_id'])
			->viaTable('{{%soft_in_comps}}', ['soft_id' => 'id']);
	}

	public function getCompsCount() {
		if (!is_null($count=$this->loaderCount('comps'))) return $count;
		if (static::compsInSoftCached()) {
			return count(ArrayHelper::getItemsByFields(static::$comps_in_soft,['soft_id'=>$this->id]));
		}
		return count($this->comps);
	}


	/**
	 * Возвращает набор компов, в которых находится ПО
	 */
	public function getHits()
	{
		return $this->hasMany(Comps::class, ['id' => 'comp_id'])
			->viaTable('{{%soft_hits}}', ['soft_id' => 'id']);
	}

	/** Уникальные ОС, независимо от количества версий. */
	public function getHits_ids(): array
	{
		return array_values(array_unique(array_column($this->hits,'id')));
	}

	/** Установки всех версий продукта. */
	public function getInstallations(): ActiveQuery
	{
		return $this->hasMany(SoftHits::class,['soft_id'=>'id']);
	}

	/** Количество ОС с продуктом без повторов по версиям. */
	public function getHitsCount() {
		return $this->loaderCount('hits') ?? count($this->hits);
	}

	/** Название продукта для вывода рядом с производителем. */
	public function getDescrWithoutVendorPrefix(): string
	{
		$name = (string)$this->descr;
		$vendor = trim($this->manufacturer->name ?? '');
		if ($vendor === '') return $name;

		// После отдельного слова-производителя должно остаться непустое название.
		return preg_replace('/^'.preg_quote($vendor, '/').'\s+(?=\S)/iu', '', $name) ?? $name;
	}

	public function getName()
	{
		return	is_object($this->manufacturer)?$this->manufacturer->name.' '.$this->descr:$this->descr;
	}

	/**
	 * Возвращает набор сканов в договоре
	 */
	public function getScans()
	{
		$scans=Scans::find()->where(['soft_id' => $this->id ])->all();
		$scans_sorted=[];
		foreach ($scans as $scan) if($scan->id == $this->scans_id) $scans_sorted[]=$scan;
		foreach ($scans as $scan) if($scan->id != $this->scans_id) $scans_sorted[]=$scan;
		return $scans_sorted;
	}

	/**
     * Возвращает количество совпадения с переданными массивами входных строк
     * @param array $strings входные строки среди которых искать продукт
     * @param array $additional дополнительные строки среди которых искать дополнительные продукты, если есть совпадения в основных
     * @return SoftHits
     */
    public function findHits(array $strings,$additional=[]) {
		return new SoftHits([
			'masks'=>$this->getItemsArray(),
			'additional_masks'=>$this->getAdditionalArray(),
			'strings'=>$strings,
			'additional_strings'=>$additional,
		]);
    }

	/**
     * Возвращает набор строк-дополнительных элементов ПО
     */
    public function getAdditionalArray()
    {
        $arrItems = explode("\n",$this->additional);
        foreach ($arrItems as $i => $item) {
            $arrItems[$i]=trim($item);
        }
        return $arrItems;
    }

    /**
     * Возвращает набор строк-элементов ПО
     */
    public function getItemsArray()
    {
        $arrItems = explode("\n",$this->items);
        foreach ($arrItems as $i => $item) {
            $arrItems[$i]=trim($item);
        }
        return $arrItems;
    }

	/** Читает основные маски из общего индекса распознавания. */
	public static function fetchItemsArray($id)
	{
		$items = static::$disable_cache ? static::findOne($id)->items : self::recognitionRows()[$id]['items'];
		return array_map('trim', explode("\n", (string)$items));
	}

	/**
	 * Возвращает набор строк-дополнительных элементов ПО
	 * @param int $id
	 * @return false|string[]
	 */
	public static function fetchAdditionalArray(int $id)
	{
		$items = static::$disable_cache ? static::findOne($id)->additional : self::recognitionRows()[$id]['additional'];
		return array_map('trim', explode("\n", (string)$items));
	}

    public function addItem($item)
    {
        if (!mb_strlen($item)) return $this->items;
        return $this->items=implode("\n",array_merge($this->getItemsArray(),[$item]));
    }

    public function subItem($item)
    {
        if (!mb_strlen($item)) return $this->items;
        return $this->items=implode("\n",array_diff($this->getItemsArray(),[$item]));
    }

    /**
     * Возвращает флаг наличия ПО в списке игнорируемого ПО
     */
    public function getIsIgnored()
    {
		return (array_search(SoftLists::getIgnoredListId(),SoftLists::getSoftLists($this->id),false)!==false);
        //return (array_search(SoftLists::getIgnoredListId(),$this->softLists_ids,false)!==false);
    }

    /**
     * Возвращает флаг наличия ПО в списке согласованного ПО
     */
    public function getIsAgreed()
    {
	    return (array_search(SoftLists::getAgreedListId(),SoftLists::getSoftLists($this->id),false)!==false);
	    //return (array_search(SoftLists::getAgreedListId(),$this->softLists_ids,false)!==false);
    }

	/**
	 * Возвращает флаг наличия ПО в списке согласованного ПО
	 */
	public function getIsFree()
	{
		return (array_search(SoftLists::getFreeListId(),SoftLists::getSoftLists($this->id),false)!==false);
		//return (array_search(SoftLists::getFreeListId(),$this->softLists_ids,false)!==false);
	}


	/**
     * Возвращает массив ключ=>значение запрошенных/всех записей таблицы
     * @param array|null $items список элементов для вывода
     * @param string $keyField поле - ключ
     * @param string $valueField поле - значение
     * @param bool $asArray
     * @return array
     */
    public static function listItems($items=null, $keyField = 'id', $valueField = 'descr', $asArray = true)
    {

        $query = static::find();
        if (!is_null($items)) $query->filterWhere(['id'=>$items]);
        if ($asArray) $query->select([$keyField, $valueField])->asArray();

        return \yii\helpers\ArrayHelper::map($query->all(), $keyField, $valueField);
    }


    /**
     * Возвращает массив ключ=>значение запрошенных/всех записей таблицы
     * @param array|null $items список элементов для вывода
     * @return string[]
     */
    public static function listItemsWithPublisher($items=null)
    {

        $query = static::find()->select(['soft.id', 'CONCAT(`manufacturers`.`name`, \' \', `soft`.`descr`) as `fullDescr`'])->asArray();
        if (!is_null($items)) $query->filterWhere(['soft.id'=>$items]);
        $query->leftJoin('manufacturers','`soft`.`manufacturers_id` = `manufacturers`.`id`');
	    $list=\app\helpers\ArrayHelper::map($query->all(), 'id', 'fullDescr');
	    asort ($list);
        return $list;
    }

	/**
	 * @inheritdoc
	 */
	public static function fetchNames()
	{
		return self::listItemsWithPublisher();
	}

	/**
	 * @inheritdoc
	 */
	public function beforeSave($insert)
	{
		if (parent::beforeSave($insert)) {
			$this->items=implode("\n",StringHelper::explode($this->items,"\n",true,true));
			$this->additional=implode("\n",StringHelper::explode($this->additional,"\n",true,true));
			return true;
		}
		return false;
	}

	/** При правке продукта пересчитывает известные установки и кандидатов по новым маскам. */
	public function afterSave($insert, $changedAttributes)
	{
		parent::afterSave($insert, $changedAttributes);
		if (static::$disable_rescan || $this->doNotRescan) return;

		if (!$insert && !array_intersect(['items','additional','manufacturers_id'], array_keys($changedAttributes))) return;
		static::resetRecognitionCache();
		static::rescanInstallations($this->id, $this->getItemsArray());
	}

	/** Возвращает ID ОС с сохранённой привязкой или отпечатком, подходящим под основные маски. */
	public static function installationCandidates(int $softId, array $masks, bool $skipArchived = false): array
	{
		// Сохранённые обнаружения нужны и при очистке масок, и после изменения правил тегирования.
		$hits = (new Query())->from('soft_hits')->select('comp_id')->where(['soft_id'=>$softId]);
		$prints = (new Query())->from('comps')->select(['id','raw_soft'])->where(['not',['raw_soft'=>null]]);
		if ($skipArchived) {
			$hits->andWhere(['not in', 'comp_id', Comps::find()->select('id')->where(['archived'=>1])]);
			$prints->andWhere(Comps::notArchivedCondition());
		}
		$ids = array_fill_keys($hits->column(), true);
		$masks = array_filter($masks, 'strlen');
		if ($masks) {
			// Якоря ^ и $ относятся к имени отдельного пакета внутри отпечатка.
			foreach ($prints->each(25) as $row) {
				if (isset($ids[$row['id']])) continue;
				foreach (SwList::decodeRaw($row['raw_soft']) ?? [] as $item) {
					$name = $item['name'] ?? null;
					if (!is_string($name)) continue;
					if (SoftHits::SearchHits($masks, [$name])) {
						$ids[$row['id']] = true;
						break;
					}
				}
			}
		}
		return array_keys($ids);
	}

	/** Пересчитывает установки продукта в режиме, заданном soft.deferred_rescan. */
	public static function rescanInstallations(int $softId, array $masks=[]): void
	{
		if (static::$disable_rescan) return;
		static::rescanHosts(static::installationCandidates($softId, $masks), $softId);
	}

	/** Ставит один рескан на ОС либо выполняет его сразу после изменения каталога. */
	public static function rescanHosts(array $ids, ?int $softId=null): void
	{
		if (!$ids) return;
		if (Yii::$app->params['soft.deferred_rescan']) {
			$pending = CompsRescanQueue::find()->select('comps_id')->where(['soft_id'=>$softId])->column();
			foreach (array_diff($ids, $pending) as $id) {
				$job = new CompsRescanQueue(['soft_id'=>$softId,'comps_id'=>$id]);
				if (!$job->save()) throw new \RuntimeException('Не удалось запланировать рескан ОС '.$id);
			}
		} else {
			foreach (Comps::find()->where(['id'=>$ids])->each() as $comp) {
				$comp->forceRescan = true;
				if (!$comp->silentSave()) throw new \RuntimeException('Не удалось пересканировать ОС '.$comp->id);
			}
		}
	}

	/** Сбрасывает карточки и индекс производителей перед распознаванием по изменённому справочнику. */
	public static function resetRecognitionCache(): void
	{
		static::$all_items = null;
		self::$recognitionRows = null;
		SwList::resetCatalogIndex();
	}

	/** Выбирает только данные, нужные для сопоставления пакетов с продуктами. */
	public static function recognitionRows(): array
	{
		if (!static::$disable_cache && self::$recognitionRows !== null) return self::$recognitionRows;
		$rows = static::find()->select(['id','manufacturers_id','items','additional'])->asArray()->indexBy('id')->all();
		if (!static::$disable_cache) self::$recognitionRows = $rows;
		return $rows;
	}

	public static function fetchAll(){
		if (static::$disable_cache) return static::find()->all();
		if (is_null(static::$all_items)) {
			/** @var Soft[] $tmp */
			$tmp=static::find()->all();
			static::$all_items=[];
			foreach ($tmp as $item) static::$all_items[$item->id]=$item;
		}
		return static::$all_items;
	}

	public static function fetchItem($id){
		if (static::$disable_cache) return static::findOne($id);
		// В карточке ОС нужны полные модели только фактически найденных продуктов.
		return static::$all_items === null ? static::findLoaded($id) : (static::$all_items[$id] ?? null);
	}

	public static function fetchItems($ids){
		$tmp=[];
		foreach ($ids as $id) $tmp[$id]=static::fetchItem($id);
		return $tmp;
	}

	public static function fetchBy($condition){
		foreach ($condition as $param=>$values) if (!is_array($values)) $condition[$param]=[$values];
		$tmp=[];
		foreach (static::fetchAll() as $item) {
			$match=true;
			foreach ($condition as $param=>$values) {
				if (!in_array($item->$param,$values)) $match=false;
			}
			if ($match) $tmp[]=$item;
		}
		return $tmp;
	}


	public static function compsInSoftCached() {
		return !is_null(static::$comps_in_soft);
	}
	public static function cacheCompsInSoft() {
		static::$comps_in_soft=(new Query())
			->select('*')
			->from('soft_in_comps')
			->all();
	}

	/**
	 * @inheritDoc
	 */
	public static function syncFindLocal($name) {
		return static::find()
			->joinWith('manufacturer')
			->where(['LOWER(CONCAT(manufacturers.name,\' \',soft.descr))'=>mb_strtolower($name)])
			->all();
	}

	/** Заменяет поля каталога независимо от даты. Возвращает null, если запись не нужна. */
	public function replaceSyncFields(array $remote, string &$log): ?bool
	{
		// Локальный ID и связи не входят в перечень полей синхронизации.
		foreach (static::$syncableFields as $field) {
			$this->$field=$remote[$field];
		}
		$changed=$this->getDirtyAttributes(static::$syncableFields);
		if (!$changed) return null;
		$log.='Заменены поля: '.implode(', ',array_keys($changed));
		return $this->silentSave(false);
	}

	/** Удаление продукта и его обнаружений выполняется в одной транзакции. */
	public function transactions(): array
	{
		return [$this->scenario=>self::OP_DELETE];
	}

	/** Освобождает паспортные связи и удаляет установки вместе с назначениями. */
	public function beforeDelete()
	{
		if (!static::$disable_rescan) $this->affectedHosts = $this->getInstallations()->select('comp_id')->distinct()->column();
		$this->comps_ids=[];
		SoftHits::removeInstallations(['soft_id'=>$this->id]);
		$this->doNotRescan=true;
		$this->silentSave(false);
		return parent::beforeDelete();
	}

	/** Повторно разрешает конфликты масок после удаления карточки. */
	public function afterDelete()
	{
		parent::afterDelete();
		if (static::$disable_rescan) return;
		static::resetRecognitionCache();
		static::rescanHosts($this->affectedHosts);
	}

}
