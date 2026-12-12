<?php
/**
 * Created by PhpStorm.
 * User: spookie
 * Date: 19.05.2023
 * Time: 16:05
 */

namespace app\components;

use app\helpers\ArrayHelper;
use app\helpers\HtmlHelper;
use app\helpers\StringHelper;
use app\models\base\ArmsModel;
use Yii;
use yii\base\Widget;
use yii\helpers\Html;

/**
 * Список связей с учётом архивности элементов и разделителей.
 * @package app\components
 * @property ArmsModel[] $models
 */
class ListObjectsWidget extends Widget
{
	public $models;				//модели, список которых нам нужен
	public $title;				//заголовок списка
	public $title_options=[];	//заголовок списка
	public $show_archived;		//флаг отображения архивного элемента
	/** @var array|callable Массив опций элемента или функция (модель, ключ), возвращающая опции. */
	public $item_options=[];
	public $card=true;			//завернуть все в разворачиваемую карточку
	public $card_options=['cardClass'=>'mb-3'];	//опции для рендера карточки
	public $archived;			//признак того что весь список состоит из архивных элементов
	public $lineBr=true;		//переносить строку между элементами
	public $glue=' ';			//чем разделять элементы
	public $show_empty=false;	//отображать виджет если список пуст
	public $message_on_empty='';//отображать сообщение вместо списка, если он пуст
	public $itemViewPath;		//путь для рендера элемента
	public $modelClass;
	/** @var callable|null Рендер составной строки вместе с подписью и вложенными ссылками. */
	public $itemRenderer;
	public $raw_items=false;	//не конвертировать текстовые итемы в HTML (уже сконверчены)
	public $unique=true;		//показывать только уникальные модели (пропускать повторяющиеся)
	public bool $gridItems=false; // Границы элементов нужны таблице при переключении режима без перезагрузки.

	/** Список в ячейке. Строки экранируются, модели сохраняют свои ссылки и маркеры. */
	public static function grid(array $models, array|callable $options=[]): string
	{
		return static::widget([
			'models'=>$models, 'item_options'=>$options, 'gridItems'=>true,
			'card'=>false, 'title'=>false, 'unique'=>false,
		]);
	}
	
	/** HTML вокруг непустого списка, например скобки рядом с IP. */
	public string $template='{items}';

	/** Выводит модели и текст без заголовка и карточки, сохраняя порядок и повторы. */
	public static function inline(array $models, array|callable $options=[], string $glue=', ', string $template='{items}', ?callable $itemRenderer=null): string
	{
		return static::widget([
			'models'=>$models, 'item_options'=>$options, 'glue'=>$glue, 'template'=>$template,
			'itemRenderer'=>$itemRenderer,
			'title'=>false, 'card'=>false, 'unique'=>false,
		]);
	}

	private $model;
	private $empty;
	private $emptyGlue=false;
	
	
	/** Определяет режим архива и оформление списка. */
	public function init(){
		parent::init();
		
		//пустой ли список?
		$this->empty=!count($this->models);
		
		//ищем в списке модель
		foreach ($this->models as $model) {
			if (is_object($model)) $this->model=$model;
			break;
		}
		
		
		//вытаскиваем заголовок из модели
		if (!isset($this->title)) {
			$this->title='$Title_error';
			if (isset($this->model)) {
				$class=get_class($this->model);
				if ($this->model->hasProperty('titles')) {
					$this->title=$class::$titles;
				} elseif ($this->model->hasProperty('title')) {
					$this->title=$class::$title;
				} else $this->title=StringHelper::className($class);
			}
		}
		
		//проверяем не содержит ли список только архивные элементы
		if (!isset($this->archived)) {
			$allArchived=true;
			foreach ($this->models as $model) $allArchived=$allArchived&&$this->isArchived($model);
			$this->archived=$allArchived;
		}
		
		if (!isset($this->card_options['cardClass']))
			$this->card_options['cardClass']='';
		
		$this->card_options['cardClass'].=' '.($this->lineBr?'line-break':'line-nobr');
		
		//если не знаем показывать ли архивные - смотрим по запросу
		if (!isset($this->show_archived)) $this->show_archived=Yii::$app->request->get(
			'showArchived',
			ShowArchivedWidget::$defaultValue
		);
		
		//склеивающий текст "пустой" его не надо скрывать между архивными элементами
		if (!strlen(trim($this->glue))) $this->emptyGlue=true;
	}
	
	private function isArchived($model) {
		if (!is_object($model)) return false;
		return $model->isArchived;
	}
	
	/** Скрывает всю разметку архивной строки при переключении режима. */
	private function archivedSpan($html): string {
		return Html::tag('span',$html,[
			'class'=>ShowArchivedWidget::$itemClass,
			'style'=>HtmlHelper::ArchivedDisplay(true,$this->show_archived),
		]);
	}

	private function glueItem($archived=false){
		if ($this->emptyGlue) return $this->glue;
		return $archived?$this->archivedSpan($this->glue):Html::tag('span',$this->glue);
	}
	
	/** Формирует список в порядке связей, добавляя разделители после проверки повторов. */
	public function run()
	{
		//если список пуст, а пустое не показываем
		if ($this->empty && !$this->show_empty) return '';
		
		$listItems=[];
		$seen=[];
		$hasActive=false;
		foreach ($this->models as $index=>$model) {
			if ($this->unique) {
				$key=is_object($model)?'model:'.$model->uuid():'text:'.$model;
				if (isset($seen[$key])) continue;
				$seen[$key]=true;
			}

			// Разделитель виден без архива, если текущий и хотя бы один предыдущий элемент активны.
			$archived=$this->isArchived($model);
			if ($listItems) $listItems[]=$this->gridItems ? ' ' : $this->glueItem($archived || !$hasActive);
			if (!$archived) $hasActive=true;

			if ($this->itemRenderer!==null) {
				$item=($this->itemRenderer)($model,$index);
				if ($archived && !$this->gridItems) $item=$this->archivedSpan($item);
			} elseif (is_object($model)) {
				$options=is_callable($this->item_options)?($this->item_options)($model,$index):$this->item_options;
				$options=ArrayHelper::recursiveOverride(['show_archived'=>$this->show_archived],$options);
				$item=isset($this->itemViewPath)
					?$this->render($this->itemViewPath,ArrayHelper::recursiveOverride(['model'=>$model],$options))
					:$model->renderItem($this->view,$options);
			} else {
				$item=$this->raw_items?$model:Yii::$app->formatter->asText($model);
			}
			if ($this->gridItems) {
				// Скрываем и контейнер, иначе на месте архивного объекта останется пустой промежуток.
				$item=Html::tag('span',$item,[
					'class'=>'grid-list-item'.($archived?' '.ShowArchivedWidget::$itemClass:''),
					'style'=>$archived ? HtmlHelper::ArchivedDisplay(true,$this->show_archived) : null,
				]);
			}
			$listItems[]=$item;
		}

		$content=implode('',$listItems);
		if ($content==='') $content=$this->message_on_empty;
		elseif ($this->template!=='{items}') {
			$content=str_replace('{items}',$content,$this->template);
			// Скобки или стрелка скрываются вместе со всем архивным списком.
			if (!$hasActive) $content=$this->archivedSpan($content);
		}

		if ($this->title) {
			//заголовок
			$content=Html::tag(
				'h4',
				$this->title,
				ArrayHelper::recursiveOverride([
					'class'=>($this->archived && !$this->show_empty)?ShowArchivedWidget::$itemClass:'',
					'style'=>HtmlHelper::ArchivedDisplay($this,$this->show_empty||$this->show_archived),
				],$this->title_options)
			).$content;
		}
		
		if (!$this->card) return $content;
		
		//карточка
		$this->card_options['content']=$content;
		return ExpandableCardWidget::widget($this->card_options);
		
		//return "<span class=\"$cssClass\" $display>{$this->link}</span> ";
	}
}
