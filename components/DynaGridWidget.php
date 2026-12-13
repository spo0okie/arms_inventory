<?php
namespace app\components;

use app\components\assets\DynaGridWidgetAsset;
use app\components\gridColumns\ColumnWrap;
use app\components\gridColumns\DefaultColumn;
use app\components\gridColumns\ItemColumn;
use app\components\integrations\IntegrationsRegistry;
use app\helpers\ArrayHelper;
use app\helpers\StringHelper;
use app\models\base\ArmsModel;
use app\models\ui\UiTablesCols;
use kartik\base\Lib;
use kartik\dynagrid\DynaGrid;
use kartik\dynagrid\DynaGridStore;
use kartik\dynagrid\models\DynaGridConfig;
use kartik\dynagrid\Module;
use kartik\grid\BooleanColumn;
use kartik\grid\DataColumn;
use kartik\grid\GridView;
use NumberFormatter;
use Yii;
use yii\base\InvalidConfigException;
use yii\data\ActiveDataProvider;
use yii\helpers\Inflector;
use yii\web\JsExpression;


class DynaGridWidget extends DynaGrid
{

	//куда-то подгружать настройки таблиц, чтобы заранее знать в контроллере какие колонки будут выводиться
	public static $visibleColumnsCache=[];
	public static $instance;
	
	public $storage=DynaGrid::TYPE_DB;
	
	/**
	 * Колонки для вывода
	 * @var array
     */
	public $columns;
	public $defaultOrder=[];
	/** До сохранения раскладки брать размер страницы из провайдера, включая его параметр URL. */
	public bool $useProviderPageSize=false;
	//public $id;
	public $header;
	public $panel;
	public $createButton;
	public $toolButton;
	public $resizableColumns=true;
	/** null включает строку итогов при непустом результате расчёта по видимой странице. */
	public $showFooter=null;
	public $gridOptions=[];
	public $options=[];
	/**
	 * @var string Адрес страницы которую открыть при сохранении настроек. Нужно указывать когда страничка с виджетом
	 * подгружается асинхронно внутрь родительской странице, о которой ничего не знает. Тогда нужно указывать родительскую
	 * явно через этот параметр
	 */
	public $pageUrl;
	
	/**
	 * @var boolean признак необходимости отобразить все колонки игнорируя сохраненную конфигурацию или по умолчанию
	 */
	public $_showAllColumns=false;
	
	
	/**
	 * данные
	 * @var ActiveDataProvider
	 */
	public $dataProvider;
	
	/**
	 * фильтр
	 * @var \app\models\base\ArmsModel
	 */
	public $filterModel;
	public $model;

	/**
	 * @var bool инфоблок документации сущности (DocsPanelWidget) над таблицей.
	 * Рендерится только на index-действии (на карточках у грида чужая сущность)
	 * и только если у сущности есть MD-страница с непустыми преамбулой/«Список».
	 */
	public $docsPanel=true;
	
	public $visibleColumns;
	
	
	protected static $_icons = [
		'iconVisibleColumn' => ['eye-open', 'eye'],
		'iconHiddenColumn' => ['eye-close', 'eye-slash'],
		'iconSortableSeparator' => ['resize-horizontal', 'arrows-alt-h'],
		'iconPersonalize' => ['wrench', 'wrench fas-fw'],
		'iconFilter' => ['filter', 'filter fa-fw'],
		'iconSort' => ['sort', 'sort fa-fw'],
		'iconConfirm' => ['ok', 'check'],
		'iconRemove' => ['remove', 'times'],
	];
	
	/**
	 * Перекрываем родительский метод, чтобы отобразить все колонки, если $_showAllColumns
	 * @param $config
	 * @return void
	 * @throws InvalidConfigException
	 */
	protected function loadGridConfig($config = [])
	{
		if ($config === false) {
			$this->_visibleKeys = []; //take visible keys from grid config
			// Сохранённая раскладка обрабатывается в parseData и всегда имеет приоритет.
			$this->_pageSize = $this->useProviderPageSize && ($pagination=$this->dataProvider->getPagination())
				? $pagination->getPageSize() : $this->_module->defaultPageSize;
			if (!$this->_showAllColumns) foreach ($this->_columns as $key => $column) {
				if (static::canReorder($column) && static::isVisible($column)) {
					$this->_visibleKeys[] = $key;
				}
			}
		} else {
			if ($this->_showAllColumns) $config['keys'] = false;
			$this->parseData($config);
		}
	}
	
	public static function fetchVisibleColumns($id) {
		//не isset: несохраненный конфиг кэшируется как null, иначе каждый вызов заново читает БД
		if (array_key_exists($id,static::$visibleColumnsCache)) return static::$visibleColumnsCache[$id];
		$dynaGridStore = new DynaGridStore([
				'id' => $id,
				'moduleId' => Module::MODULE,
				'storage' => DynaGrid::TYPE_DB,
				//'userSpecific' => $this->userSpecific,
				//'dbUpdateNameOnly' => $this->dbUpdateNameOnly,
			]
		);
		$data=$dynaGridStore->fetch('dataAttr');
		return static::$visibleColumnsCache[$id]=isset($data['keys'])?$data['keys']:null;
	}
	
	/** Единый ID для чтения раскладки перед поиском и для вывода списка. */
	public static function resolveGridId(string $modelClass, ?string $id=null): string
	{
		$indexId=StringHelper::class2Id($modelClass).'-index';
		// Вкладки и другие самостоятельные таблицы той же модели сохраняют свои ключи.
		if ($id!==null && $id!==$indexId) return $id;
		return $modelClass::$indexGridId??$indexId;
	}

	/**
	 * Конвертирует видимые колонки в видимые атрибуты (нужно для контроллеров, для формирования поиска и Join)
	 * (т.к. в бд хранятся хэши от колонок, а не сами колонки)
	 * @param string                     $id
	 * @param \app\models\base\ArmsModel $model
	 * @return mixed
	 * @throws InvalidConfigException
	 */
	public static function fetchVisibleAttributes($model,$id,$default=null) {
		$id=static::resolveGridId($model::class,$id);
		// Только основной список наследует раскладку модели. У вкладки свой начальный набор.
		if ($default===null && $id===static::resolveGridId($model::class)) $default=$model::$defaultColumns??null;
		$visible=[];
		foreach (array_keys($model->attributeData()) as $attr) {
			if (static::tableColumnIsVisible($id,$attr,$default)) {
				$visible[]=$attr;
			}
		}
		return $visible;
	}
	
	
	/** Проверяет имя атрибута по ключам сохранённой раскладки Kartik. */
	public function columnIsVisible($col,$visibleColumns) {
		if (is_null($visibleColumns)) return true;
		// В строковом формате «атрибут:формат» Kartik не допускает дефисы, например name-like.
		return in_array($this->getColumnKey(['attribute'=>$col]),$visibleColumns,true);
	}
	
	
	/** Готовит строки видимых колонок после применения раскладки, сортировки и размера страницы. */
	protected function initWidget()
	{
		if (YII_ENV=='test') $this->_showAllColumns=true;
		parent::initWidget();
		$hasPageTotal=false;
		foreach ($this->gridOptions['columns'] as $index=>$column) {
			$prepare=$column['preparePage']??null;
			// Yii ожидает в footer готовый HTML. Статические подписи оставляем как есть.
			$footer=($column['footer']??null) instanceof \Closure ? $column['footer'] : null;
			if (!$prepare && !$footer) continue;
			if ($footer) {
				unset($this->gridOptions['columns'][$index]['footer']);
				if ($this->gridOptions['showFooter']===false) {
					if (!$prepare) continue;
					$footer=null;
				}
			}
			unset($this->gridOptions['columns'][$index]['preparePage']);
			if ($this->_isSubmit) continue;
			// Запрашиваем модели только после применения сохранённого размера страницы.
			$rows ??= $this->gridOptions['dataProvider']->getModels();
			if (!$rows) continue;
			if ($prepare) $prepare($rows);
			if ($footer) {
				$total=$footer($rows);
				$this->gridOptions['columns'][$index]['footer']=$total;
				if ($total!=='') $hasPageTotal=true;
			}
		}
		$this->gridOptions['showFooter']??=$hasPageTotal;
		if (is_null($this->visibleColumns))
			$this->visibleColumns=static::fetchVisibleColumns($this->id);
		DynaGridWidgetAsset::register($this->view);
	}
	
	public function run()
	{
		//формируем ID по умолчанию
		if (!isset($this->id)) {
			$this->id= Yii::$app->controller->id.'-'. Yii::$app->controller->action->id;
		}
		
		//если явной модели у нас нет, то вытаскиваем ее сами
		if (!isset($this->model)) {
			if (!is_null($this->filterModel)) {
				$this->model=$this->filterModel;
			} elseif (count($models=$this->dataProvider->getModels())) {
				$this->model=reset($models);
			}

		}

		//инфоблок документации сущности над таблицей (plans/help-inline.md):
		//только на index (на карточках грид - чужая сущность); пустой не рендерится
		if ($this->docsPanel
			&& $this->model instanceof ArmsModel
			&& (Yii::$app->controller->action->id??null)==='index'
		) {
			echo DocsPanelWidget::widget(['model'=>$this->model]);
		}
		
		//переопределяем рендер конфига на наш кастомный в котором можно передать кастомный путь для формы
		Yii::$app->getModule('dynagrid')->configView='@app/components/views/dynagrid/config';
		//устанавливаем такой путь если надо
		if (isset($this->pageUrl)) $this->view->params['grid-settings-action']=$this->pageUrl;
		
		$this->gridOptions=ArrayHelper::recursiveOverride([
			'id'=>$this->id,
			'formatter' => [
				'class' => 'yii\i18n\Formatter',
				'nullDisplay' => '',
				'currencyCode'=>'',
				'decimalSeparator'=>',',
				'numberFormatterSymbols' => [
					NumberFormatter::CURRENCY_SYMBOL => '',
				],
			],
			'export'=>['options'=>['class'=>'btn btn-light border-secondary']],
			'exportConfig'=>[GridView::EXCEL=>[],GridView::CSV=>[],GridView::JSON=>[],GridView::TEXT=>[]],
			'panel'=>$this->panel ?? [
					'type' => GridView::TYPE_DEFAULT,
					'heading' => $this->header,
					'before' => $this->createButton,
				],
			'toolbar' => [
				['content'=>$this->toolButton],
				['content'=>'{dynagrid}'],
				//['content'=>'{dynagridFilter}{dynagridSort}{dynagrid}'],
				['content'=>'{export}'],
				//иконка справки страницы переехала в правый край breadcrumbs
				//(views/layouts/main.php) — единый тогглер для списка и карточки
			],
			'condensed' => true,
			'dataProvider' => $this->dataProvider,
			'filterModel' => $this->filterModel,
			'tableOptions' => [
				'class'=>'table-condensed table-striped table-bordered table-hover'.($this->resizableColumns?' table-dynaGrid-noWrap':'')
			],
			'resizableColumns'=>$this->resizableColumns,
			'resizableColumnsOptions'=>[
				'store'=>new JsExpression('{
							get: function (key,def) {return def},
							set: function (key,val) {persistResizeColumn(key,val)}
						}'),
				//только видимые: скрытая CSS-ом колонка (уровни доступов, AccessLevelSwitchWidget)
				//иначе получает ручку не на месте, а соседняя ручка тянет невидимую колонку.
				//Таблицу в неактивной вкладке это не ломает: инициализация ждёт видимости
				//(visibilityWaitTimeout)
				'selector'=>'tr th:visible',
				'visibilityWaitTimeout'=>500,
				'debug'=>1,
			],
			'persistResize'=>true,
			'responsive'=>!ArrayHelper::getValue($this->gridOptions,'floatHeader'),
			'showFooter'=>$this->showFooter,
		],$this->gridOptions);
		
		$this->options=ArrayHelper::recursiveOverride([
			'id'=>$this->id,
			'resizable-columns-id'=>$this->id,
		],$this->options);
		
		// Yii добавляет форму фильтра в обёртку DynaGrid, за пределами вложенного
		// PJAX-контейнера (#146). Поручаем её штатному обработчику того же PJAX.
		if ($this->gridOptions['pjax']??false) {
			$this->gridOptions['pjaxSettings']['options']['formSelector']??='#'.$this->id.' form[data-pjax]';
		}
		
		
		// Единое правило для всех колонок, включая связанные объекты в шаблонах item.
		LinkObjectWidget::withoutDelete(fn()=>parent::run());
		
	}
	
	/**
	 * Класс сущности грида для gridColumns() провайдеров: грид обычно
	 * строится по search-модели (CompsSearch) — поднимаемся к базовому
	 * классу, чтобы провайдеры и кэши работали с каноническим именем
	 */
	protected function integrationModelClass(): string
	{
		$class = get_class($this->model);
		while (str_ends_with($class, 'Search')
			&& ($parent = get_parent_class($class))
			&& is_subclass_of($parent, ArmsModel::class)
		) $class = $parent;
		return $class;
	}

	/**
	 * Проставляет ключи там где колонка определена без ключа
	 * @param $columns
	 * @return array
	 */
	public function setColumnKeys($columns) {
		foreach ($columns as $attr=>$data) {
			if (is_null($data)||empty($data)) {	//если определение колонки пустое - выкидываем ее вообще
				unset($columns[$attr]);
			} elseif (!is_array($data) && is_numeric($attr)) {//если оно определено как просто значение массива без именованного индекса
				unset($columns[$attr]);		//разопределяем старое
				$columns[$data]=[];			//определяем новое в виде 'attr'=>[]
			}
		}
		return $columns;
	}
	
	/**
	 * Заполняет определение колонки аттрибутами по умолчанию
	 * @param $attr
	 * @param $data
	 * @return array|mixed
	 * @throws \Throwable
	 */
	public function defaultColumn($attr,$data=[]) {
		//задаем класс колонки по умолчанию
		$data=ArrayHelper::setTreeDefaultValue($data,['contentOptions','class'],$attr.'_col');

		//тот же класс — ячейке строки фильтров: иначе CSS, прячущий колонку по td.<attr>_col
		//(AccessLevelSwitchWidget), оставляет её фильтр и шапка съезжает относительно данных.
		//Дописываем, а не по умолчанию: у колонки могут быть свои filterOptions['class']
		$filterClass=(string)($data['filterOptions']['class']??'');
		if (!preg_match('/(^|\s)'.preg_quote($attr.'_col','/').'(\s|$)/',$filterClass))
			$data['filterOptions']['class']=trim($filterClass.' '.$attr.'_col');
		
		// Для нумерации и действий ключ каталога заменяет отсутствующий атрибут модели.
		$colId=str_replace('-','_',$data['attribute']??$attr);
		$data=ArrayHelper::setTreeDefaultValue($data,['headerOptions','data-resizable-column-id'],$colId);
		
		//Расставляем ширины колонок
		if (UiTablesCols::colWidthsExist($this->id)) {
			//если ширина сохранена - проставляем ее
			//иначе 7%, т.к если совсем ничего не поставить (а в этом месте у нас точно есть сохраненные столбцы)
			//они поделят 100% ширины таблицы меж собой и эта будет с шириной 0
			$width=UiTablesCols::fetchColWidth($this->id,$colId) ?: 7;
			$data=ArrayHelper::setTreeDefaultValue($data,['headerOptions','style'],"width:$width%");
			//та же ширина — отдельным атрибутом: style плагин ширин перезаписывает замером, а
			//переключатель уровней доступов (AccessLevelSwitchWidget) раскладывает видимые
			//колонки именно от сохранённых ширин
			$data=ArrayHelper::setTreeDefaultValue($data,['headerOptions','data-base-width'],$width);
		}
		
		// Ширина нужна всем колонкам, формат и метаданные поля понимает только DataColumn.
		if (isset($data['class']) && !is_a($data['class'],\yii\grid\DataColumn::class,true)) return $data;

		$data['attribute']??=$attr;
		$data['format']??='raw';
		$attribute=$data['modelAttribute']??$data['attribute'];
		$model=$data['model']??$this->model;

		// Yii привязывает ввод к filterAttribute. Строка в filter заменяет поле готовым HTML.
		$filter=$data['filter']??null;
		$searchable=$filter!==false && !is_string($filter) && $this->filterModel instanceof \yii\base\Model
			&& $this->filterModel->isAttributeActive($data['filterAttribute']??$data['attribute']);
		$data['label']=AttributeHintWidget::widget([
			'model'=>$model,
			'attribute'=>$attribute,
			'label'=>$data['label']??null,
			'hint'=>$data['hint']??null,
			'mode'=>$searchable?'search':'grid',
		]);
		$data['encodeLabel']=false;
		
		unset($data['hint']);
		unset($data['model']);
		unset($data['modelAttribute']);
		
		if (!isset($data['class']) && !isset($data['value']) && $model?->hasMethod('attributeIsLink')
			&& ($model->attributeIsLink($attr) || isset($model->getAttributeData($attr)['ref']))) {
			//ссылка (linksSchema) или read-only вычисляемая ссылка (ref) — структурно, не тип
			$data['class']=DefaultColumn::class;
		}

		if (!isset($data['class']) && !isset($data['value']) && $model?->hasMethod('getAttributeTypeClass')) {
			//класс колонки выбирает сам тип атрибута (см. types/*::gridColumnClass).
			//Грид — слой отображения: если тип колонки не выводится (напр. вычисляемое
			//grid-поле search-модели без объявления), падаем на дефолтную колонку ниже,
			//а не роняем весь грид (строгость типов остаётся на API-контракте).
			try {
				$data['class']=$model->getAttributeTypeClass($attr)->gridColumnClass();
			} catch (\Throwable $e) {}
		}

		if (!isset($data['class']) && !isset($data['value'])) {
			$data['class']=$attr==='name'?ItemColumn::class:DefaultColumn::class;
		}

		// Собственный HTML и редакторы подключаются явно. null запрашивает наследование режима.
		$custom=isset($data['value']) || ($data['class']??null)!==DefaultColumn::class;
		if (array_key_exists('wrapMode',$data) || (!$custom && $model instanceof ArmsModel)) {
			$data['headerOptions']+=ColumnWrap::headerOptions(
				$this->id,$colId,$model instanceof ArmsModel ? $model : null,$attribute,$data['wrapMode']??null
			);
		}
		unset($data['wrapMode']);
		return $data;
	}
	
	
	
	public function prepareColumns() {
		//порядок колонок по умолчанию
		$defaultOrder=$this->defaultOrder;

		//переопределяем вводный массив, если колонка задана как просто значение массива с именем атрибута
		$columns=$this->setColumnKeys($this->columns);

		//колонки интеграций (docs/dev/integrations.md §5 «Колонки в списках»): generic-врезка,
		//views/*/columns.php о них не знают. Вне defaultOrder и с
		//visible=false => скрыты по умолчанию, включаются персонализацией.
		//+= не перекрывает одноимённую колонку, объявленную самим гридом
		if ($this->model instanceof ArmsModel) {
			$columns += IntegrationsRegistry::gridColumnConfigs($this->integrationModelClass());
		}
		
		$prepared=[];
		//кладем видимые колонки
		foreach ($defaultOrder as $attr) {
			if (isset($columns[$attr])) $prepared[]=$this->defaultColumn($attr,$columns[$attr]);
		}
		
		//кладем остальные
		foreach ($columns as $attr=>$data) if (array_search($attr,$defaultOrder)===false) {
			$column=$this->defaultColumn($attr,$columns[$attr]);
			if (count($defaultOrder)) $column['visible']=false;
			$prepared[]=$column;
		}
		
		$this->columns=$prepared;
		parent::prepareColumns();
	}
	
	/**
	 * Выдернутый в отдельный кусок кода обработчик сохранения параметров DynaGrid.
	 * Зачем? Затем что Dynagrid виджет обрабатывает сохранение сам и при этом обновляет страницу.
	 * Если мы асинхронно подгружаем в свою страничку другую содержащую Dynagrid, то при сохранении откроется другая.
	 * Если мы при этом подменим URL на свой для обновления странички, то в корневой странице нет обработчика сохранения
	 * и изменения не сохранятся. Чтобы они сохранились, надо вставить вот этот обработчик.
	 * @param string $id идентификатор таблицы
	 * @return boolean
	 * @throws InvalidConfigException
	 */
	public static function handleSave(string $id) {
		$gridConfig=new DynaGridConfig([
			'id'=>$id,
			'moduleId'=>'dynagrid',
		]);
		if (!empty($_POST[$id.'-dynagrid'])
			&&
			$gridConfig->load(Yii::$app->request->post())
			&&
			$gridConfig->validate()
		) {
			$delete = ArrayHelper::getValue($_POST, 'deleteFlag', 0) == 1;
			$store = new DynaGridStore([
				'id' => $id,
				'moduleId' => 'dynagrid',
				'storage' => DynaGrid::TYPE_DB,
				//'userSpecific' => true,
				//'dbUpdateNameOnly' => $this->dbUpdateNameOnly,
			]);
			
			if ($delete) {
				$store->delete();
			} else {
				$store->save([
					'page' => $gridConfig->pageSize,
					'theme' => $gridConfig->theme,
					'keys' => ArrayHelper::explode(',', $_POST['visibleKeys']),
					'filter' => $gridConfig->filterId,
					'sort' => $gridConfig->sortId,
				]);
			}
			return true;
		}
		return false;
	}
	
	/**
	 * Fetches the column label
	 *
	 * @param  mixed  $key  the column key
	 * @param  mixed  $column  the column object / configuration
	 *
	 * @return string
	 * @throws InvalidConfigException
	 */
	protected function getColumnLabel($key, $column)
	{
		if (is_string($column)) {
			$matches = $this->matchColumnString($column);
			$attribute = $matches[1];
			if (isset($matches[5])) {
				return $matches[5];
			} //header specified is in the format "attribute:format:label"
			
			return $this->getAttributeLabel($attribute);
		} else {
			$label = $key;
			if (is_array($column)) {
				if (!empty($column['label'])) {
					$label = $column['label'];
				} elseif (!empty($column['header'])) {
					$label = $column['header'];
				} elseif (!empty($column['attribute'])) {
					$label = $this->getAttributeLabel($column['attribute']);
				} elseif (!empty($column['class'])) {
					$class = Lib::explode('\\', $column['class']);
					$label = Inflector::camel2words(end($class));
				}
			}
			
			return Lib::trim($label);
		}
	}
	
	/**
	 * Проверяет, будет ли отрендерена колонка $columnName в таблице $tableId
	 * если колонки выводимые по умолчанию это $defaultColumns
	 * @param string     $tableId
	 * @param string     $columnName
	 * @param null|array $defaultColumns
	 * @return bool
	 */
	public static function tableColumnIsVisible(string $tableId, string $columnName, $defaultColumns=null) {
		$visibleColumns=DynaGridWidget::fetchVisibleColumns($tableId);
		//если у нас загрузились настройки колонок таблицы, то работаем с ними
		if (is_array($visibleColumns)) {
			if (!isset (static::$instance)) static::$instance = new static();
			return static::$instance->columnIsVisible($columnName,$visibleColumns);
		}
		
		//если настроек таблицы нет, но есть колонки по умолчанию работаем с ними
		if (!empty($defaultColumns)) {
			//есть ли эта колонка в списке по умолчанию
			return !(array_search($columnName,$defaultColumns)===false);
		}
		
		//иначе выводится все что есть
		return true;
	}
	
}
