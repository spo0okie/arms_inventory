<?php

namespace app\models;

use app\helpers\ArrayHelper;
use app\models\base\ArmsModel;
use app\models\base\HistoryReader;
use app\types\StringType;
use yii\db\ActiveRecord;
use yii\db\Expression;

/**
 * This is the model class for table "arms".
 *
 * @property int $id Идентификатор
 * @property int $master_id Идентификатор
 * @property string $updated_at Время обновления
 * @property string $updated_by Автор обновления
 * @property string $updated_comment  Внешние ссылки
 * @property string $changed_attributes  Внешние ссылки
 
 * @property int $secondsSinceUpdate Секунды с момента обновления
 * @property ArmsModel $masterInstance
 */
class HistoryModel extends ArmsModel
{
	/** @var HistoryReader|null Только для вывода страницы. Запись журнала не использует этот кэш. */
	public ?HistoryReader $journalReader=null;

	/**
	 * @var string[] Изменение каких полей журнала не считать изменением записи
	 * (если изменения ограничиваются этими полями, то запись не обновляется)
	 */
	public static $ignoreFieldChanges=['id','master_id','updated_at','updated_by','changed_attributes','updated_comment'];
	
	/**
	 * @var string[] Какие поля передавать в связанные журналы при внесении изменений
	 */
	public static $initiatorFields=['updated_at','updated_by','updated_comment'];
	
	
	/**
	 * @var string[] Какие "полезные" атрибуты изменились (сюда не вписываются $ignoreFieldChanges)
	 */
	public $changedAttributes;
	
	/**
	 * @var string Что будет записано в changed_attributes если объект удален
	 */
	public const DELETED_FLAG='object_deleted';

	/**
	 * @return array[] Ссылками на объекты каких классов являются атрибуты
	 * $linksSchema=[
	 * 		'services_ids'=>[
	 * 			Service::class,		//на какой класс ссылаемся
	 * 			'acls_ids',			//если там есть обратная ссылка, то в каком аттрибуте
	 * 		],
	 * 		'user_id'=>[
	 * 			Users::class,
	 * 			'loader'=>'user'	//как загрузчик этого объекта называется в мастер-классе
	 * 		],
	 * ];
	 */
	public function getLinksSchema() {
		if (isset($this->attrsCache['linkSchema'])) return $this->attrsCache['linkSchema'];
		return $this->attrsCache['linkSchema']=$this->masterInstance->getLinksSchema();
	}
	
	/**
	 * Откручиваем поведения для many-2-many ссылок, т.к. тут все по другому
	 * @return array
	 */
	public function behaviors()
	{
		return [];
	}
	
	/**
	 * @var string[] Обратный индекс загрузчик => атрибут со ссылками (собирается при инициализации)
	 */
	protected $linksLoaders=[];
	
	/**
	 * @var HistoryModel предыдущая запись в журнале
	 */
	public $previous;
	
	public $masterClass;	//какого класса история
	protected $masterClassInstance;	//экземпляр мастер класса для обращений к не static методам
	
	/**
	 * Получить экземпляр, создать при необходимости
	 * @return ArmsModel
	 */
	public function getMasterInstance() {
		if (!isset($this->masterClassInstance))
			$this->masterClassInstance=new $this->masterClass();
		return $this->masterClassInstance;
	}
	
	public function getHistoryMaster($id) {
		/** @var ArmsModel $masterClass */
		$masterClass=$this->masterClass;
		return $masterClass::findOne($id);
	}
	
	public function attributeData()
	{
		return ArrayHelper::recursiveOverride($this->masterInstance->attributeData(),[
			'updated_comment'=>[
				'Пояснение',
				'indexHint'=>'Пояснение к изменениям',
				'typeClass'=>\app\types\TextType::class,
			]
		]);
	}

	/**
	 * Типы атрибутов определяет мастер-модель: у истории собственные
	 * rules (default null + safe), по которым резолвер тип не выведет.
	 * Сначала штатный резолвинг (attributeData уже мастеровский + свои
	 * оверрайды), не вышло - добираем резолвером мастера (его rules).
	 */
	public function getAttributeTypeClass(string $attribute): \app\types\AttributeTypeInterface
	{
		try {
			return parent::getAttributeTypeClass($attribute);
		} catch (\Throwable $e) {
			try {
				return $this->masterInstance->getAttributeTypeClass($attribute);
			} catch (\Exception $error) {
				// После удаления связи её ID ещё может храниться в журнале. Показываем исходный текст.
				if ($this->hasAttribute($attribute) && preg_match('/_ids?$/',$attribute)
					&& !$this->attributeIsLink($attribute) && !$this->getAttributeData($attribute)) {
					return new StringType();
				}
				throw $error;
			}
		}
	}

	public function rules() {
		$attributes=array_keys($this->attributes);
		return [
			//все поля кроме тех что явно для истории по умолчанию null
			[array_diff($attributes,static::$ignoreFieldChanges),'default','value'=>null],
			[$attributes,'safe'],
		];
	}
	
	
	/**
	 * Найти последнюю запись в журнале для известного master_id
	 * @param $master_id
	 * @return array|ActiveRecord|null
	 */
	public static function findLast($master_id) {
		return static::find()
			->where(['master_id'=>$master_id])
			->orderBy(['id'=>SORT_DESC])
			->one();
	}
	
	/**
	 * Найти запись в журнале для известного master_id на период времени
	 * @param $master_id
	 * @param $timestamp
	 * @return array|ActiveRecord|null
	 */
	public static function findOnTimestamp($master_id,$timestamp) {
		return static::find()
			->where(['master_id'=>$master_id])
			->andWhere(['<=','updated_at',$timestamp])
			->orderBy(['id'=>SORT_DESC])
			->limit(1)
			->one();
	}

	/**
	 * Пакетный аналог findOnTimestamp для видимой колонки.
	 * @param array $requests [момент => [ID объекта => ID объекта]]
	 * @return array [момент => [ID объекта => версия]]
	 */
	public static function findOnTimestamps(array $requests): array
	{
		// Без даты нет подходящей версии. Для одиночной ссылки достаточно штатного поиска.
		unset($requests['']);
		if (!$requests) return [];
		if (count($requests)===1 && count(reset($requests))===1) {
			$date=array_key_first($requests);
			$id=array_key_first($requests[$date]);
			$record=static::findOnTimestamp($id,$date);
			return $record ? [$date=>[$id=>$record]] : [];
		}
		// Последнюю запись определяет ID, в том числе при совпадении времени двух изменений.
		// На каждую дату передаём только запрошенные ID. Сами снимки читаем один раз.
		$query=null;
		$dates=array_keys($requests);
		foreach ($dates as $index=>$date) {
			$part=static::find()->select(['version'=>'MAX(id)'])
				->where(['master_id'=>$requests[$date]])
				->andWhere(['<=','updated_at',$date])
				->groupBy('master_id');
			// Для единственной даты получаем нужные версии сразу, без второго обращения к БД.
			if (count($dates)===1) {
				return [$date=>static::find()->where(['id'=>$part])->indexBy('master_id')->all()];
			}
			$part->addSelect(['master_id','moment'=>new Expression((string)$index)]);
			if ($query===null) $query=$part;
			else $query->union($part,true);
		}
		$matches=$query->asArray()->all();
		if (!$matches) return [];
		$records=static::find()->where(['id'=>array_unique(array_column($matches,'version'))])->indexBy('id')->all();
		$result=[];
		foreach ($matches as $match) {
			$result[$dates[$match['moment']]][$match['master_id']]=$records[$match['version']]??null;
		}
		return $result;
	}
	
	/**
	 * Упрощает поле для возможности сравнения (если это массив, то сортирует и превращает в строку)
	 * @param $field
	 * @return string
	 */
	public static function simplifyField($field) {
		if (is_array($field)) {
			sort($field);
			return implode(',',$field);
		}
		return $field;
	}
	
	/**
	 * Сравнивает значения полей (предварительно упрощая их, если это массивы)
	 * @param $f1
	 * @param $f2
	 * @return bool
	 */
	public static function compareFields($f1,$f2) {
		return static::simplifyField($f1)==static::simplifyField($f2);
	}
	
	/**
	 * Признак журналирования аттрибута:
	 * что мы ведем его историю, он у нас есть в таблице и его изменения не игнорируются
	 * @param $attr
	 * @return bool
	 */
	public function attributeIsJournaling($attr) {
		//если у нас вообще нет такого атрибута то не журналируем
		//if (!isset($this->attributes[$attr])) return false;
		//если мы его не можем записывать, то не журналируем
		if (!$this->canSetProperty($attr)) return false;
		//если его изменения нас не интересуют, то не журналируем
		if (array_search($attr,static::$ignoreFieldChanges)!==false) return false;
		return true;
	}
	
	/**
	 * Сравнивает запись в журнале с другой записью
	 * @param null $record
	 */
	public function compareRecords($record=null) {
		$this->changedAttributes=[];
		foreach ($this->attributes as $attr=>$value) {
			if (!$this->attributeIsJournaling($attr)) continue;
			$current=$this->$attr;
			$other=$record->$attr;
			if (!static::compareFields($current,$other)) $this->changedAttributes[]=$attr;
		}
	}
	
	/**
	 * Заполняет модель записи журнала значениями исходной модели
	 * @param ArmsModel         $record
	 * @param HistoryModel|null $initiator Кто инициатор изменений (через many2many один объект может менять многие)
	 */
	public function fillRecord(ArmsModel $record, $initiator=null) {
		//$schema=$this->getTableSchema();
		foreach ($this->attributes as $attr=>$value) {
			if (!$this->canSetProperty($attr)) continue;
			//$type=$schema->columns[$attr]->type;
			switch ($attr) {
				case 'master_id':	//ссылка на ID оригинального объекта
					$this->$attr=$record->id;
					break;
				case 'changed_attributes':	//заполняется позже
				case 'id':					//не заполняется
					break;
				default:
					//если у нас есть инициатор и это поле надо брать из него
					if (isset($initiator) && static::isInitiatorAttr($attr)) {
						if (!$record->canGetProperty($attr)) break;
						$value=$initiator->$attr;
					} else {
						//иначе берем из основного объекта
						if (!$record->canGetProperty($attr)) break;
						$value=static::simplifyField($record->$attr);
					}
					//if (is_null($value) && ($type=='text' || $type=='string'))
					//	$value='';
					//грузим в журнал аттрибут
					$this->$attr=$value;
					
			}
		}
	}
	
	
	/**
	 * Является ли поле аттрибутом который надо брать из инициатора если он передан
	 * @param $attr
	 * @return bool
	 */
	public static function isInitiatorAttr($attr) {
		return array_search($attr,static::$initiatorFields)!==false;
	}
	
	/**
	 * Вытаскивает ID связанных объектов из текстового поля
	 * @param $attr
	 * @return array|int
	 */
	public function fetchLinkIds($attr){
		$ids=[];
		// Запятые без ID не обозначают объект. Сохраняем порядок и повторы реальных ссылок.
		foreach (explode(',',(string)($this->$attr??'')) as $id) {
			if (trim($id)!=='') $ids[]=(int)$id;
		}
		return $ids;
	}
	
	/**
	 * @var HistoryModel|null|false Предыдущая (по id) запись журнала для отображения
	 * изменений (false - ещё не загружалась). Не пересекается с $previous:
	 * тот участвует в механике записи журнала и указывает на последнюю запись
	 * ДО сохранения этой.
	 */
	protected $previousRecord=false;

	/**
	 * Предыдущая (по id) запись журнала этого же объекта - база для отображения
	 * изменений «старое → новое» в карточке изменений (issue #194)
	 * @return HistoryModel|null null - это первая запись журнала
	 */
	public function getPreviousRecord() {
		if ($this->previousRecord===false) {
			$this->previousRecord=isset($this->id)?
				static::find()
					->where(['master_id'=>$this->master_id])
					->andWhere(['<','id',$this->id])
					->orderBy(['id'=>SORT_DESC])
					->limit(1)
					->one()
				:null;
		}
		// Последняя карточка может обращаться к версии за границей страницы.
		if ($this->previousRecord && $this->journalReader) $this->previousRecord->journalReader=$this->journalReader;
		return $this->previousRecord;
	}

	/**
	 * Подсунуть предыдущую запись без запроса
	 * (при выводе списка карточек соседние записи уже загружены провайдером)
	 * @param HistoryModel|null $record
	 */
	public function setPreviousRecord($record) {
		$this->previousRecord=$record;
	}

	/**
	 * Эта запись - об удалении объекта
	 * @return bool
	 */
	public function isDeletionRecord(): bool {
		return $this->changed_attributes===static::DELETED_FLAG;
	}

	/**
	 * Изменённые атрибуты для отображения в карточке изменений: из changed_attributes,
	 * только существующие и журналируемые (в старых записях могут остаться имена
	 * атрибутов из прежних версий схемы таблицы)
	 * @return string[]
	 */
	public function changedAttributesList(): array {
		if ($this->isDeletionRecord()) return [];
		$list=[];
		foreach (ArrayHelper::explode(',',(string)$this->changed_attributes) as $attr) {
			if (!$this->hasAttribute($attr)) continue;
			if (!$this->attributeIsJournaling($attr)) continue;
			$list[]=$attr;
		}
		return $list;
	}

	/**
	 * Атрибут является множеством значений: его изменения отображаются списками
	 * выбывших/добавленных значений, а не «старое → новое». Это множественные
	 * ссылки (_ids), JSON и списки строк
	 * @param string $attr
	 * @return bool
	 */
	public function attributeIsMultiValue(string $attr): bool {
		if ($this->attributeIsLink($attr)) return str_ends_with($attr,'_ids');
		$type=$this->getAttributeTypeClass($attr);
		return $type instanceof \app\types\JsonType
			|| $type instanceof \app\types\StringArrayType;
	}

	/**
	 * Значение атрибута-множества в виде набора элементов для сравнения:
	 * множественные ссылки - ID объектов, JSON - элементы «ключ: значение»
	 * (не распарсился - одно значение целиком), списки строк - строки
	 * (в журнале они хранятся строкой через запятую, см. simplifyField)
	 * @param string $attr
	 * @return array
	 */
	public function attributeValueSet(string $attr): array {
		if ($this->attributeIsLink($attr)) return $this->fetchLinkIds($attr);
		$value=(string)$this->$attr;
		if (!strlen($value)) return [];
		if ($this->getAttributeTypeClass($attr) instanceof \app\types\JsonType) {
			$decoded=json_decode($value,true);
			if (!is_array($decoded)) return [$value];
			$items=[];
			foreach ($decoded as $key=>$item) {
				$items[]=$key.': '.(is_scalar($item)?$item:json_encode($item,JSON_UNESCAPED_UNICODE));
			}
			return $items;
		}
		return ArrayHelper::explode(',',$value);
	}

	/**
	 * Разница атрибута-множества с предыдущей записью журнала
	 * @param string $attr
	 * @return array ['added'=>[...], 'removed'=>[...]]
	 */
	public function attributeSetDiff(string $attr): array {
		$previous=$this->getPreviousRecord();
		$old=is_object($previous)?$previous->attributeValueSet($attr):[];
		$new=$this->attributeValueSet($attr);
		return [
			'added'=>array_values(array_diff($new,$old)),
			'removed'=>array_values(array_diff($old,$new)),
		];
	}

	/**
	 * Diff значения атрибута силами его типа (отпечатки софта/железа и т.п.,
	 * см. AttributeTypeInterface::diffValues): только изменения вместо пары
	 * полных значений
	 * @param string $attr
	 * @return array|null ['added'=>[],'removed'=>[],'changed'=>[]] готовых
	 * HTML-элементов; null - у типа нет собственного diff-представления
	 */
	public function attributeTypedDiff(string $attr): ?array {
		if ($this->attributeIsLink($attr)) return null;
		$previous=$this->getPreviousRecord();
		return $this->getAttributeTypeClass($attr)->diffValues(
			is_object($previous)?$previous->$attr:null,
			$this->$attr
		);
	}

	/**
	 * Загрузить объект-ссылку в состоянии на дату этой записи журнала
	 * @param string $attr
	 * @param int    $id
	 * @return ActiveRecord|null
	 */
	public function fetchLinkOnRecordDate(string $attr,$id) {
		if ($id===null || trim((string)$id)==='') return null;
		return $this->fetchLinksOnRecordDate($attr,[(int)$id])[0];
	}

	/**
	 * В карточке передаются только добавленные или удалённые ID.
	 * @return (ArmsModel|null)[] Пропуски сохраняются для показа номера удалённого объекта.
	 */
	public function fetchLinksOnRecordDate(string $attr,array $ids): array
	{
		$class=$this->attributeLinkClass($attr);
		if ($this->journalReader) return $this->journalReader->links($class,$ids,$this->updated_at);
		// Вне страницы журнала нет общего состояния между вызовами.
		return array_map(fn($id)=>$class::fetchJournalRecord($id,$this->updated_at),$ids);
	}

	/**
	 * Грузит предыдущую запись журнала
	 */
	public function loadPrevious() {
		//ищем последнюю запись
		$this->previous=static::findLast($this->master_id);
		
		//если ничего не нашлось - создаем пустую
		if (!isset($this->previous)) $this->previous=new static();
	}
	
	/**
	 * Загрузить связанный объект
	 * @param $attr
	 * @param $id
	 * @return ArmsModel|null
	 */
	public function attributeFetchLink($attr, $id) {
		/** @var ArmsModel $class */
		$class=$this->attributeLinkClass($attr);
		return $class::findOne($id);
	}
	
	/**
	 * Вносит в журнал при необходимости запись
	 * @param ArmsModel    $record	Чье изменение вносим в журнал
	 * @param HistoryModel|null $initiator Кто инициатор изменений (через many2many один объект может менять многие)
	 * @return false
	 */
	public function journal(ArmsModel $record, $initiator=null) {
		//заполняем запись в журнал
		$this->fillRecord($record,$initiator);

		//переносим пользовательский комментарий к изменению с мастер-модели (issue #205).
		//только у инициатора изменений; в связанные журналы он расходится штатно как
		//initiatorField updated_comment (см. $initiatorFields / fillRecord)
		if (!isset($initiator) && $this->hasAttribute('updated_comment') && strlen((string)$record->historyComment)) {
			$this->updated_comment=$record->historyComment;
		}

		//грузим предыдущую запись
		$this->loadPrevious();

		//сравниваем
		$this->compareRecords($this->previous);

		//ничего важного не изменилось и нет пользовательского комментария — запись не нужна.
		//но если пользователь оставил комментарий (issue #205), запись создаём даже без изменений
		if (!count($this->changedAttributes) && !strlen((string)$this->updated_comment)) return false;
		
		if ($this->hasAttribute('changed_attributes')) {
			$this->changed_attributes=implode(',',$this->changedAttributes);
		}
		
		if ($this->save()) {
			//если инициатор изменений не передан, значит мы и есть инициатор
			// и надо передать информацию об изменениях связанным объектам
			if (!isset($initiator)) $this->spreadOverLinkedJournals($this);
			
			return true;
		}
		return false;
	}
	
	/**
	 * Вносит в журнал запись об удалении объекта
	 * @param ArmsModel    $record	Чье изменение вносим в журнал
	 * @param HistoryModel|null $initiator Кто инициатор изменений (через many2many один объект может менять многие)
	 * @return false
	 */
	public function journalDeletion(ArmsModel $record, $initiator=null) {
		//заполняем запись в журнал
		$this->fillRecord($record,$initiator);
		
		if ($this->hasAttribute('changed_attributes')) {
			$this->changed_attributes=static::DELETED_FLAG;
		}
		
		//все установленные атрибуты считаем измененными чтобы обновились все ссылки которые там могут быть
		$this->changedAttributes=array_keys($this->attributes);
		
		if ($this->save()) {
			//если инициатор изменений не передан, значит мы и есть инициатор
			// и надо передать информацию об изменениях связанным объектам
			if (!isset($initiator)) $this->spreadOverLinkedJournals($this);
			return true;
		}
		return false;
	}
	
	/**
	 * @param HistoryModel $initiator
	 */
	public function spreadOverLinkedJournals(HistoryModel $initiator) {
		//перебрать изменившиеся поля
		foreach ($this->changedAttributes as $attribute) {
			//проверить что он ссылка на объект, который имеет обратную ссылку на нас и журналирует ее изменения
			if (!$this->attributeIsReverseJournaling($attribute)) continue;
			
			// если у нас есть предыдущая запись, то сравниваем значения этого поля чтобы найти что поменялось
			if (is_object($this->previous)) {
				//найти какие ссылки добавились/пропали
				//чтобы найти изменяющиеся позиции надо
				//найти пересечение массивов - не меняющиеся позиции
				//найти объединение массивов - все позиции
				//вычесть пересечение из объединения - только меняющиеся позиции
				$changed = ArrayHelper::setsSymDiff(
					$this->fetchLinkIds($attribute),
					$this->previous->fetchLinkIds($attribute)
				);
			} else {
				//если предыдущая запись не загружена (а при удалении она не загружена)
				//то обрабатываем все ссылки на которые ссылался удаленный объект
				$changed=$this->fetchLinkIds($attribute);
			}
			//загрузить объекты-ссылки
			foreach ($changed as $id) {
				$link=$this->attributeFetchLink($attribute,$id);
				if (is_null($link)) continue; // мало ли
				//вызвать для них historyCommit($initiator)
				$link->historyCommit($initiator);
			}
		}
	}
	
	/**
	 * Найти пользователя из updated_by
	 * @return array|ActiveRecord|null
	 */
	public function getUpdatedByUser() {
		if (!$this->updated_by) return null;
		if ($this->journalReader) return $this->journalReader->author($this->updated_by);
		return Users::find()
			->where(['Login'=>$this->updated_by])
			->one();
	}
	
	/**
	 * Есть ли аттрибут в changed_attributes
	 * @param string $attr
	 * @return bool
	 */
	public function attributeIsChanged(string $attr){
		if (!isset($this->changedAttributes))
			$this->changedAttributes=ArrayHelper::explode(',',$this->changed_attributes);
		
		return in_array($attr,$this->changedAttributes);
	}
	
	/**
	 * Атрибут является ссылкой на объект, который журналирует обратную ссылку на этот объект.
	 * Т.е. если у нас этот аттрибут изменился, то нужно будет пнуть все добавленные и удаленные из него объекты
	 * на предмет журналирования изменений.
	 * @param string $attr
	 * @return bool
	 */
	public function attributeIsReverseJournaling(string $attr) {
		if (!$this->attributeIsLink($attr)) return false;
		
		//выясним, есть ли обратная ссылка у этого аттрибута
		$reverseLinkAttr=$this->attributeReverseLink($attr);
		//если нет, то нечего журналировать
		if (!$reverseLinkAttr) return false;

		//подтянем класс
		/** @var ArmsModel $class */
		$class=$this->attributeLinkClass($attr);
		$instance=new $class();
		$historyClass=$instance->getHistoryClass();
		
		//если у нас этот класс не ведет историю, то и нечего журналировать
		if (!$historyClass) return false;
		
		
		/** @var HistoryModel $journal */
		$journal=new $historyClass();
		
		//у нас есть класс истории и есть аттрибут-обратная ссылка. Возвращаем ведется ли его журнал
		return $journal->attributeIsJournaling($reverseLinkAttr);
	}
	
	
	
	/**
	 * Получить объекты, на которые ссылается аттрибут
	 * @param string $attr
	 * @return ActiveRecord[]|ActiveRecord
	 */
	public function fetchLinks(string $attr){
		if (str_ends_with($attr,'_id')) return $this->fetchLinkOnRecordDate($attr,$this->$attr);

		$links=$this->fetchLinksOnRecordDate($attr,$this->fetchLinkIds($attr));
		return array_values(array_filter($links));
	}
	
	/**
	 * Перекрываем getter аттрибутов, чтобы эмулировать параметры мастер-класса
	 * Идея такая:
	 * мы просим атрибут serviceUser, у нас такого нет
	 * но мы знаем что это getter для атрибута service_user_id
	 * тогда мы просто грузим нужный объект и отдаем, (как будто у нас есть такой атрибут)
	 * @param $name
	 * @return mixed|null
	 */
	public function __get($name)
	{
		// если мы знаем что такой геттер в мастер классе хранит свои ссылки в другом аттрибуте, то грузим ссылки
		// например геттер serviceUser хранит ссылки в service_user_id
		if (isset($this->linksLoaders[$name])) {
			return $this->fetchLinks($this->linksLoaders[$name]);
		}
		
		return parent::__get($name);
	}
	
	/**
	 * @inheritdoc
	 */
	public function init()
	{
		parent::init();
		
		//строим кэша обратного индекса загрузчиков атрибутов
		foreach ($this->attributes as $attr=>$value) {
			//ищем загрузчик аттрибута
			$loader = $this->attributeLinkLoader($attr);
			//если нашелся - запоминаем пару загрузчик-атрибут
			if ($loader) $this->linksLoaders[$loader] = $attr;
		}
		
		$this->trigger(self::EVENT_INIT);
	}
}
