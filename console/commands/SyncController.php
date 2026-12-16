<?php
/**
 * @link http://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license http://www.yiiframework.com/license/
 */

namespace app\console\commands;

use app\console\ConsoleException;
use app\helpers\ArrayHelper;
use app\helpers\RestHelperException;
use app\models\base\ArmsModel;
use app\models\Soft;
use app\models\Comps;
use yii\console\Controller;
use app\helpers\RestHelper;
use yii\db\Connection;
use yii\db\Query;
use yii\db\Transaction;
use yii\helpers\Inflector;
use yii\mutex\MysqlMutex;

/**
 * This command echoes the first argument that you have entered.
 *
 * This command is provided as an example for you to learn how to create console commands.
 *
 * @author Qiang Xue <qiang.xue@gmail.com>
 * @since 2.0
 */
class SyncController extends Controller
{
	/** @var RestHelper  */
	private $remote=null;
	
	//загруженные объекты удаленной системы
	private $loaded=[];
	
	//массив объектов от которых была произведена миграция и которые надо после проверить на осиротевшесть
	private $detached=[];
	
	//массив тех что подобрали локально
	private $local=[];
	
	//массив уже синхронизированных
	private $synced=[];
	
	public static $debug=true;

	/** @var bool удалить локальные карточки ПО, которых нет в справочнике источника */
	public $replace=false;

	/** Опция замены доступна только для импорта справочника ПО. */
	public function options($actionID)
	{
		$options=parent::options($actionID);
		if ($actionID==='soft') $options[]='replace';
		return $options;
	}
	
	/**
	 * Инициализация удаленной системы
	 * @param $url
	 * @param $user
	 * @param $pass
	 */
	public function initRemote($url,$user,$pass) {
		$this->remote = new RestHelper();
		$this->remote->unsecureSSL=true;
		$this->remote->init($url,$user,$pass);
	}
	
	static function getClassPath($path) {
		return (strpos($path,'\\')===false)?'app\\models\\'.$path:$path;
	}
	
	static function getClassName($path) {
		if (strpos($path,'\\')===false) return $path;
		$classPath=explode('\\',$path);
		return end($classPath);
	}
	
	/**
	 * сохранить обнаруженный локальный объект в хранилище
	 * @param $class string класс объекта
	 * @param $key string значение ключа
	 * @param $object array|object сам объект
	 */
	public function storeFound(string $class, string $key, $object) {
		if (!isset($this->local[$class])) $this->local[$class]=[];
		$this->local[$class][$key]=$object;
	}
	
	/**
	 * сохранить синхронизированный объект в хранилище
	 * @param $class string класс объекта
	 * @param $key string значение ключа
	 * @param $object array|object сам объект
	 */
	public function storeSynced(string $class, string $key, $object) {
		if (!isset($this->synced[$class])) $this->synced[$class]=[];
		$this->synced[$class][$key]=$object;
	}
	
	
	/**
	 * сохранить отключенный объект в хранилище
	 * это те объекты ссылки на которые мы перенаправили в другое место
	 * их надо после синхронизации проверять на осиротевшесть
	 * @param string $class класс объекта
	 * @param string $linkClass
	 * @param array  $remote		//объект, который сейчас будет перенацелен
	 * @throws ConsoleException
	 */
	public function storeDetachedReverse(string $class, string $linkClass, array $remote) {
		if (!isset($this->detached[$class])) $this->detached[$class]=[];
		
		$classPath=self::getClassPath($class);
		
		//находим локальный объект до перенацеливания
		$currentLinking=$this->getLocalObject($linkClass,$remote);
		if (is_null($currentLinking)) return; //нечего сохранять
		
		//какое поле ссылается на отключаемый объект
		$linkField=$classPath::$syncableReverseLinks[$linkClass];
		
		//находим тот объект, на который сейчас ссылается перенацеливаемый
		$detached=$classPath::findOne($currentLinking->$linkField);
		if (is_null($detached)) return; //нечего сохранять
		
		$this->loaded[$class][$detached->id]=$detached;
	}
	
	
	/**
	 * Загружает справочник по страницам. Публикует результат после проверки всех записей.
	 * @param string $class  класс загружаемого объекта (в виде url-id)
	 * @param array $params
	 * @param string $storeClass в какой класс сохраняем (в виде Camel)
	 */
	public function loadRemote(string $class, $params=[], $storeClass='')
	{
		$records = [];
		$total = null;
		$pageSize = 100;
		$storeClass = $storeClass ?: Inflector::camelize($class);
		$params['sort'] = 'id';
		$params['per-page'] = $pageSize;
		$this->stdout("Loading $storeClass ... ");
		for ($page = 1; ; $page++) {
			try {
				$params['page'] = $page;
				$rows = $this->remote->getObjects($class, 'index', $params);
			} catch (\Throwable $e) {
				throw new ConsoleException("Не удалось загрузить страницу $page справочника $class: ".$e->getMessage(),
					['URL'=>$this->remote->request], 0, $e);
			}
			$headers = array_change_key_case($this->remote->responseHeaders, CASE_LOWER);
			$count = filter_var($headers['x-pagination-total-count'] ?? null, FILTER_VALIDATE_INT);
			if ($count === false || $count < 0 || ($total !== null && $count !== $total)) {
				throw new ConsoleException("Справочник $class, страница $page: отсутствует или изменилось общее число записей.");
			}
			$total = $count;
			$pages = (int)ceil($total / $pageSize);
			// Yii возвращает ноль страниц для пустого справочника.
			if ((string)($headers['x-pagination-current-page'] ?? '') !== (string)$page
				|| (string)($headers['x-pagination-page-count'] ?? '') !== (string)$pages
				|| !is_array($rows) || !array_is_list($rows) || count($rows) !== min($pageSize, $total - count($records))) {
				throw new ConsoleException("Справочник $class, страница $page: ответ API не соответствует ожидаемой странице.");
			}
			foreach ($rows as $row) {
				$id = filter_var($row['id'] ?? null, FILTER_VALIDATE_INT);
				if (!$id || $id < 0 || isset($records[$id])) {
					throw new ConsoleException("Справочник $class, страница $page: отсутствующий, неверный или повторный ID записи.");
				}
				$records[$id] = $row;
			}
			if ($page >= $pages) break;
		}
		$this->stdout("OK ($total objects, $pages pages)\n");
		$this->loaded[$storeClass] = $records;
	}
	
	/**
	 * Вернуть все загруженные удаленные объекты указанного класса
	 * @param string $class
	 * @return mixed
	 * @throws ConsoleException
	 */
	public function getLoadedClass(string $class) {
		if (!isset($this->loaded[$class]))
			throw new ConsoleException("Class $class not loaded!");
		return $this->loaded[$class];
	}
	
	/**
	 * Найти локальный объект нужного класса у соответствующий $remote
	 * @param string $class
	 * @param array $remote
	 */
	public function getLocalObject(string $class, array $remote) {
		$classPath=static::getClassPath($class);
		$className=static::getClassName($class);
		
		
		//поле по которому ищем локальный объект
		$name=$classPath::$syncKey;
		
		//$localSearch=$classPath::find()->where([$name=>$remote[$name]])->all();
		if (!isset($this->local[$className][$remote[$name]])) {
			$localSearch=$classPath::syncFindLocal($remote[$name]);
			if ($this->replace && $classPath===Soft::class && count($localSearch)>1) {
				// Остальные дубли пройдут штатную проверку перед удалением.
				$cards=ArrayHelper::index($localSearch,'id');
				$protected=self::passportSoftIds()->andWhere(['p.soft_id'=>array_keys($cards)])->column();
				$localSearch=[$cards[min($protected ?: array_keys($cards))]];
			}
			
			//если в качестве ключа выбран $name, то по нему не должно искаться несколько объектов
			if (count($localSearch)>1) throw new ConsoleException('Got multiple objects with same name',[
				'Name'=>$remote[$name],
				'Objects Found'=>$localSearch
			]);
			
			$obj=count($localSearch)?reset($localSearch):null;
			$this->storeFound($className,$remote[$name],$obj);
		}
		
		return $this->local[$className][$remote[$name]];
	}
	
	/**
	 * Синхронизировать загруженный удаленный объект $object класса $class в локальную базу
	 * @param string $class
	 * @param array  $remote
	 * @param array  $overrides
	 * @throws ConsoleException
	 */
	public function syncSingle(string $class, array $remote, $overrides=[]) {
		//полный путь до класса
		$class=self::getClassPath($class);
		$className=self::getClassName($class);
		
		//поле по которому ищем локальный объект
		$name=$class::$syncKey;
		
		
		//каждому удаленному ищем локальный
		/** @var $local ArmsModel */
		
		if (isset($this->synced[$className][$remote[$name]])) {
			$local=$this->synced[$className][$remote[$name]];
			if (!count($overrides)) return $local;

		} else {
			$local=$this->getLocalObject($class,$remote);
		}
		
		
		$log='';
		if (is_null($local)) {
			//если нет - создаем
			echo "Local {$remote[$name]} missing! ";
			$local=$class::syncCreate($remote,$overrides,$log,$this->remote);
			$sync=$local->silentSave(false);
		} elseif ($this->replace && $class===Soft::class) {
			// При замене источник определяет содержимое даже для более старых карточек.
			$sync=$local->replaceSyncFields($remote,$log);
		} else {
			//иначе обновляем
			$sync=$local->syncFields($remote,$overrides,$log,$this->remote);
		}

		if (!is_null($sync)) {
			echo "{$remote[$name]}: $log ";
			echo $sync?" - OK":" - ERR";
			echo "\n";
		}
		
		if ($sync===false) throw new ConsoleException('Error saving local object!',[
			'Local'=>$local,
			'Remote'=>$remote,
			'Overrides'=>$overrides
		]);

		//синхронизируем прямые ссылки
		
		//вытаскиваем для удобства список ссылок из этого класса на других
		$linksClasses=$class::$syncableDirectLinks;
		
		//грузим объекты на которые ссылаемся
		$objectLinks=$this->getRemoteDirectLinks($remote,$class);
		
		//перебираем их по полям-ссылкам
		foreach ($objectLinks as $linkField=>$object) {
			//выясняем поле которое в ссылающемся объекте указывает на этот
			$linkClass=$linksClasses[$linkField];
			//TODO запомнить тот на который ссылались до сих пор
			//$this->storeDetachedReverse($class,$linkClass,$object);
			//находим/создаем в локальной БД такой объект
			$localLink=$this->syncSingle($linkClass,$object);
			//прописываем прямую ссылку на него
			if ($local->$linkField!=$localLink->id) {
				$local->$linkField=$localLink->id;
				$local->silentSave(false);
			}
		}




		//на этом этапе сам объект загружен, но есть ли у нас ссылки на него??


		//вытаскиваем для удобства список ссылок из других классов на этот
		$classLinks=$class::$syncableReverseLinks;
		//грузим фактически ссылающиеся на наш объекты
		$objectLinks=$this->getRemoteReverseLinks($remote,$class);
		//перебираем их по классам
		foreach ($objectLinks as $linkClass=>$objects) {
			//выясняем поле которое в ссылающемся объекте указывает на этот
			$link=$classLinks[$linkClass];
			
			//перебираем ссылающиеся объекты и "ссылаем их на новый"
			foreach ($objects as $object) {
				//TODO Запомнить объекты куда раньше ссылались эти
				$this->storeDetachedReverse($class,$linkClass,$object);
				$this->syncSingle($linkClass,$object,[$link=>$local->id]);
			}
		}
		
		//вытаскиваем для удобства список ссылок из других классов на этот
		/* public static $syncableMany2ManyLinks=[
			'soft_ids'=>'Soft,softList_ids'
		]; */
		$linksDefinitions=$class::$syncableMany2ManyLinks;
		//грузим фактически ссылающиеся на наш объекты
		$objectLinks=$this->getRemoteMany2ManyLinks($remote,$class);
		//перебираем их по классам
		foreach ($objectLinks as $linkClass=>$objects) {
			//выясняем поле которое в ссылающемся объекте указывает на этот
			[$linkClass,$reverseLink]=explode(',',$linksDefinitions[$linkClass]);
			
			//перебираем ссылающиеся объекты и "ссылаем их на новый"
			foreach ($objects as $object) {
				//TODO Запомнить объекты куда раньше ссылались эти
				//$this->storeDetachedReverse($class,$linkClass,$object);
				$this->syncSingle($linkClass,$object,[$reverseLink=>$local->id]);
			}
		}
		$this->storeSynced($className,$remote[$name],$local);
		return $local;
	}
	
	
	/**
	 * Синхронизация простых объектов (без ссылок)
	 * @param string $class класс локальных объектов
	 * @throws ConsoleException
	 */
	public function syncSimple(string $class){
		//грузим локальные объекты
		//$locals=$class::find()->all();
		//от предварительной загрузки всех локальных пришлось отказаться,
		//т.к. сравнение строк в PHP и MySQL идет по разному
		//получался сценарий когда в PHP «интеграл» == "интеграл", а в Mysql нет
		//А при поиске каждого в базе - такой херни нет
		
		$classPath=explode('\\',$class);
		$className=end($classPath);
		
		//перебираем удаленные
		foreach ($this->getLoadedClass($className) as $id=>$remote) {
			$this->syncSingle($class,$remote);
		}
	}
	
	/**
	 * Загружает объекты ссылающиеся на удаленный
	 * @param array  $remote удаленный объект
	 * @param string $class класс удаленного объекта (грузим то мы его в виде массива, класс не виден)
	 * @return array массив обратных ссылок
	 * @throws ConsoleException
	 */
	public function getRemoteReverseLinks(array $remote, string $class) {
		$classes=$class::$syncableReverseLinks;
		/* public static $syncableReverseLinks=[
		   	'ManufacturersDict'=>'manufacturers_id'
		]; */
		$links=[];
		foreach ($classes as $class => $link) {
			$links[$class]=ArrayHelper::findByField(
				$this->getLoadedClass($class),	//ищем все объекты такого класса
				$link,							//у которых ссылка $link
				$remote['id']					//указывает на $remote
			);
		}
		return $links;
	}
	
	/**
	 * Загружает объекты ссылающиеся на удаленный
	 * @param array  $remote удаленный объект
	 * @param string $class класс удаленного объекта (грузим то мы его в виде массива, класс не виден)
	 * @return array массив ссылок field=>object
	 * @throws ConsoleException
	 */
	public function getRemoteDirectLinks(array $remote, string $class) {
		$classes=$class::$syncableDirectLinks;
		/* public static $syncableDirectLinks=[
			'manufacturers_id'=>'Manufacturers',
			'type_id'=>'TechTypes',
		]; */
		$links=[];
		foreach ($classes as $link=>$class) {
			$linkSearch=ArrayHelper::findByField(
				$this->getLoadedClass($class),	//ищем все объекты такого класса
				'id',						//$id которых
				$remote[$link]					//указывает ссылка $link у $remote
			);
			//фактически с конкретным $id у нас только один объект
			if (count($linkSearch)) $links[$link]=reset($linkSearch);
		}
		return $links;
	}
	
	/**
	 * Загружает объекты ссылающиеся на удаленный
	 * @param array  $remote удаленный объект
	 * @param string $class класс удаленного объекта (грузим то мы его в виде массива, класс не виден)
	 * @return array массив обратных ссылок
	 * @throws ConsoleException
	 */
	public function getRemoteMany2ManyLinks(array $remote, string $class) {
		$definitions=$class::$syncableMany2ManyLinks;
		/* public static $syncableMany2ManyLinks=[
			'soft_ids'=>'Soft,softList_ids'
		]; */
		$links=[];
		foreach ($definitions as $link=>$definition) {
			[$linkClass,$reverseLink]=explode(',',$definition);
			$links[$link]=[];
			foreach ($remote[$link] as $linkedId) {
				$linkSearch=ArrayHelper::findByField(
					$this->getLoadedClass($linkClass),	//ищем все объекты такого класса
					'id',						//$id которых
					$linkedId					//указывает ссылка $link у $remote
				);
				//фактически с конкретным $id у нас только один объект
				if (count($linkSearch))
					$links[$link][]=reset($linkSearch);
			}
		}
		return $links;
	}
	
	/**
	 * Подтянуть вендоров
	 * @param $url
	 * @param $user
	 * @param $pass
	 */
    public function actionManufacturers(string $url, string $user='', string $pass='')
    {
    	$this->initRemote($url,$user,$pass);
		$this->loadRemote('manufacturers-dict');
		$this->loadRemote('manufacturers');
		//static::syncSimple('app\models\ManufacturersDict');
		//print_r($this->loaded);
		static::syncSimple('app\models\Manufacturers');
    }
	
	
	/**
	 * Подтянуть типы оборудования
	 * @param $url
	 * @param $user
	 * @param $pass
	 */
	public function actionTechTypes(string $url, string $user='', string $pass='')
	{
		$this->initRemote($url,$user,$pass);
		$this->loadRemote('tech-types');
		static::syncSimple('TechTypes');
	}
	
	/**
	 * Подтянуть типы оборудования
	 * @param $url
	 * @param $user
	 * @param $pass
	 */
	public function actionTechModels(string $url, string $user='', string $pass='')
	{
		$this->initRemote($url,$user,$pass);
		$this->loadRemote('manufacturers-dict');
		$this->loadRemote('manufacturers');
		$this->loadRemote('tech-types');
		$this->loadRemote('tech-models',['expand'=>'nameWithVendor']);
		$this->loadRemote('scans',['expand'=>'fileSize,fileDate,name']);
		//static::syncSimple('app\models\ManufacturersDict');
		//print_r($this->loaded);
		static::syncSimple('TechModels');
	}
	
	/**
	 * Импортирует карточки ПО и связи компонентов. С --replace удаляет карточки, отсутствующие в источнике.
	 * @param $url
	 * @param $user
	 * @param $pass
	 */
	public function actionSoft(string $url, string $user='', string $pass='')
	{
		$this->initRemote($url,$user,$pass);
		$this->loadRemote('manufacturers-dict');
		$this->loadRemote('manufacturers');
		$this->loadRemote('soft',['expand'=>'name,parents_ids']);
		$remoteCards=$this->getLoadedClass('Soft');
		$db=Soft::getDb();
		$mutex=new MysqlMutex(['db'=>$db]);
		// Сериализуем параллельные sync/soft от сопоставления карточек до записи связей.
		if (!$mutex->acquire(__METHOD__,30)) {
			throw new ConsoleException('Не удалось получить блокировку импорта справочника ПО.');
		}
		$cache = Soft::$disable_cache;
		$rescan = Soft::$disable_rescan;
		Soft::$disable_cache = Soft::$disable_rescan = true;
		try {
			// Во время импорта не сканируем один и тот же отпечаток для каждой карточки.
			$before = Soft::recognitionRows();
			[$added,$deleted]=$this->replace
				? $this->replaceSoftCatalog($db,$remoteCards)
				: $this->syncSoftCatalog($db,$remoteCards);
			$changed = $before != Soft::recognitionRows();
		} finally {
			Soft::$disable_cache = $cache;
			Soft::$disable_rescan = $rescan;
			$mutex->release(__METHOD__);
		}
		if ($changed && !$rescan) {
			Soft::resetRecognitionCache();
			// Новые маски могут совпасть даже на ОС без прежних обнаружений.
			Soft::rescanHosts(Comps::find()->select('id')->where(['not',['raw_soft'=>null]])->column());
		}
		if ($added!==null) {
			$this->stdout("Добавлено связей компонентов ПО: $added.\n");
		} elseif ($remoteCards) {
			$this->stdout("Источник не передал parents_ids. Обработаны только карточки ПО.\n");
		}
		if ($this->replace) $this->stdout("Удалено карточек ПО: $deleted.\n");
	}

	/** Выполняет замену в транзакции и при ошибке восстанавливает нетранзакционные привязки. */
	private function replaceSoftCatalog(Connection $db, array $remoteCards): array
	{
		if (!$remoteCards) throw new ConsoleException('Получен пустой каталог ПО. Замена отменена.');
		$listLinks=[];
		try {
			return $db->transaction(function (Connection $db) use ($remoteCards,&$listLinks): array {
				return $this->syncSoftCatalog($db,$remoteCards,$listLinks);
			}, Transaction::SERIALIZABLE);
		} catch (\Throwable $error) {
			// MyISAM не откатывает удаление из списков ПО. Восстанавливаем эти строки под той же блокировкой.
			try {
				foreach ($listLinks as $link) {
					$db->createCommand()->upsert('soft_in_lists',$link,false)->execute();
				}
			} catch (\Throwable $restoreError) {
				throw new ConsoleException('Не удалось восстановить привязки списков ПО: '.$restoreError->getMessage(),
					['Ошибка импорта'=>$error->getMessage()],0,$error);
			}
			throw $error;
		}
	}

	/** Импортирует карточки и возвращает число добавленных связей и удалённых карточек. */
	private function syncSoftCatalog(Connection $db, array $remoteCards, array &$listLinks=[]): array
	{
		if ($this->replace) {
			$manufacturers=$this->getLoadedClass('Manufacturers');
			foreach ($remoteCards as $remoteId=>$card) {
				$name=$card[Soft::$syncKey]??null;
				$manufacturerId=$card['manufacturers_id']??null;
				// Для штатного сопоставления карточки нужны имя и производитель из той же выгрузки.
				if (!is_string($name) || trim($name)===''
					|| !(is_int($manufacturerId) || is_string($manufacturerId)) || !isset($manufacturers[$manufacturerId])) {
					throw new ConsoleException("Карточка ПО $remoteId: для замены нужны имя и производитель из справочника источника.");
				}
			}
		}

		$localIds=[];
		foreach ($remoteCards as $remoteId=>$card) {
			$localIds[$remoteId]=(int)$this->syncSingle('Soft',$card)->id;
		}
		// Удаляем отсутствующие карточки до проверки циклов: их связи больше не участвуют в графе.
		$deleted=$this->replace ? $this->deleteMissingSoft($db,$localIds,$listLinks) : 0;
		$added=null;
		if (array_column($remoteCards,'parents_ids')!==[]) {
			$added=$this->replace
				? $this->addSoftComponentLinks($db,$remoteCards,$localIds)
				: $db->transaction(fn(Connection $db): int => $this->addSoftComponentLinks($db,$remoteCards,$localIds));
		}
		return [$added,$deleted];
	}

	/** Карточки из паспортов действующих ОС имеют приоритет при выборе и защищены от удаления. */
	private static function passportSoftIds(): Query
	{
		return (new Query())->select('p.soft_id')->distinct()->from(['p'=>'soft_in_comps'])
			->leftJoin(['c'=>'comps'],'c.id=p.comp_id')
			->where(['or',['c.archived'=>null],['<>','c.archived',1]]);
	}

	/** Удаляет отсутствующие карточки штатным методом модели вместе с их привязками. */
	private function deleteMissingSoft(Connection $db, array $localIds, array &$listLinks): int
	{
		$keep=array_fill_keys($localIds,true);
		if (isset($keep[0]) || count($keep)!==count($localIds)) {
			throw new ConsoleException('Не удалось однозначно сопоставить карточки ПО. Замена отменена.');
		}
		// В SERIALIZABLE проверка защищает паспортные связи от новых записей до конца замены.
		$protected=self::passportSoftIds()
			->andWhere(['not in','p.soft_id',$localIds])->orderBy('p.soft_id')->column($db);
		if ($protected) {
			throw new ConsoleException('Замена отменена. Сначала сохраните в источнике или перенесите паспортные привязки ПО: '.implode(', ',$protected));
		}
		$listTable=$db->createCommand("SHOW TABLE STATUS WHERE Name = 'soft_in_lists'")->queryOne();
		$saveListLinks=in_array($listTable['Engine']??null,['MyISAM','Aria'],true);
		$deleted=0;
		foreach (Soft::find()->each() as $card) {
			if (isset($keep[$card->id])) continue;
			// Сохраняем строки только тех карточек, которые затронет штатное удаление.
			if ($saveListLinks) {
				foreach ((new Query())->from('soft_in_lists')->where(['soft_id'=>$card->id])->all($db) as $link) {
					$listLinks[]=$link;
				}
			}
			// Штатное удаление запускает очистку связей и правил тегирования.
			if ($card->delete()!==1) {
				throw new ConsoleException("Не удалось удалить карточку ПО $card->id. Замена отменена.");
			}
			$deleted++;
		}
		return $deleted;
	}

	/** Добавляет допустимые связи внутри транзакции и возвращает число новых пар. */
	private function addSoftComponentLinks(Connection $db, array $remoteCards, array $localIds): int
	{
		$matches=array_count_values($localIds);
		$parents=[];
		foreach ((new Query())->select(['component_id','parent_id'])->from('soft_components')->each(1000,$db) as $edge) {
			$parents[$edge['component_id']][$edge['parent_id']]=true;
		}

		$added=0;
		foreach ($remoteCards as $remoteId=>$card) {
			$remoteParents=$card['parents_ids']??null;
			if (!is_array($remoteParents) || !array_is_list($remoteParents)) {
				$this->stderr("Пропущены связи карточки $remoteId: ожидается список parents_ids.\n");
				continue;
			}
			$componentId=$localIds[$remoteId];
			foreach ($remoteParents as $remoteParent) {
				$remoteParentId=(is_int($remoteParent) || is_string($remoteParent))
					? filter_var($remoteParent,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])
					: false;
				if ($remoteParentId===false) {
					$this->stderr("Пропущена связь карточки $remoteId: некорректный ID родителя.\n");
					continue;
				}
				if (!isset($localIds[$remoteParentId])) {
					$this->stderr("Пропущена связь $remoteId → $remoteParentId: родитель отсутствует в выгрузке.\n");
					continue;
				}
				$parentId=$localIds[$remoteParentId];
				if ($matches[$componentId]>1 || $matches[$parentId]>1) {
					$this->stderr("Пропущена связь $remoteId → $remoteParentId: неоднозначное сопоставление карточек.\n");
					continue;
				}
				if (isset($parents[$componentId][$parentId])) continue;
				if (self::wouldCreateSoftComponentCycle($parents,$componentId,$parentId)) {
					$this->stderr("Пропущена связь $remoteId → $remoteParentId: циклическая привязка.\n");
					continue;
				}

				// Уникальный индекс пары защищает от дублей при параллельном добавлении.
				$added+=$db->createCommand()->upsert('soft_components',[
					'component_id'=>$componentId,
					'parent_id'=>$parentId,
				],false)->execute();
				$parents[$componentId][$parentId]=true;
			}
		}
		return $added;
	}

	/** Проверяет, достижим ли компонент по цепочке родителей, включая самоссылку. */
	private static function wouldCreateSoftComponentCycle(array $parents, int $componentId, int $parentId): bool
	{
		$pending=[$parentId];
		$visited=[];
		while ($pending) {
			$id=array_pop($pending);
			if ($id===$componentId) return true;
			if (isset($visited[$id])) continue;
			$visited[$id]=true;
			foreach (array_keys($parents[$id]??[]) as $nextId) {
				$pending[]=$nextId;
			}
		}
		return false;
	}
	
	/**
	 * Подтянуть ПО
	 * @param $url
	 * @param $user
	 * @param $pass
	 */
	public function actionSoftLists(string $url, string $user='', string $pass='')
	{
		Soft::$disable_cache=true;
		Soft::$disable_rescan=true;
		$this->initRemote($url,$user,$pass);
		$this->loadRemote('manufacturers-dict');
		$this->loadRemote('manufacturers');
		$this->loadRemote('soft',['expand'=>'name']);
		$this->loadRemote('soft-lists',['expand'=>'soft_ids']);
		static::syncSimple('SoftLists');
	}
	
	/**
	 * Подтянуть Лицензии
	 * @param $url
	 * @param $user
	 * @param $pass
	 */
	public function actionLicGroups(string $url, string $user='', string $pass='')
	{
		Soft::$disable_cache=true;
		Soft::$disable_rescan=true;
		$this->initRemote($url,$user,$pass);
		$this->loadRemote('manufacturers-dict');
		$this->loadRemote('manufacturers');
		$this->loadRemote('soft',['expand'=>'name']);
		$this->loadRemote('lic-types');
		$this->loadRemote('lic-groups',['expand'=>'soft_ids']);
		//static::syncSimple('app\models\ManufacturersDict');
		//print_r($this->loaded);
		static::syncSimple('LicGroups');
	}

	/**
	 * Подтянуть Контрагентов
	 * @param $url
	 * @param $user
	 * @param $pass
	 */
	public function actionPartners(string $url, string $user='', string $pass='')
	{
		$this->initRemote($url,$user,$pass);
		$this->loadRemote('partners');
		static::syncSimple('Partners');
	}
}
