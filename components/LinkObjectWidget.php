<?php
namespace app\components;

use app\models\base\ArmsModel;
use app\models\HistoryModel;
use Yii;
use yii\base\Widget;
use yii\helpers\Html;
use app\helpers\StringHelper;
use yii\helpers\Url;

/** Ссылка на объект с доступными в текущем представлении действиями. */
class LinkObjectWidget extends Widget
{
	private static bool $deleteDisabled=false;

	/** Отключает удаление во всех ссылках фрагмента, включая вложенные item и списки. */
	public static function withoutDelete(callable $render): mixed
	{
		// Восстанавливаем режим внешнего грида или карточки даже при ошибке рендера.
		$previous=self::$deleteDisabled;
		self::$deleteDisabled=true;
		try {
			return $render();
		} finally {
			self::$deleteDisabled=$previous;
		}
	}

	public $updateHint=null;
	public $deleteHint=null;
	public $undeletableMessage=null;
	public $confirmMessage=null;
	public $hideUndeletable=null;			//скрывать замочек неудаляемого объекта (null значит скрывать если задано $undeletableMessage)
	public $archived=null;					//явное указание, что объект архивирован
	public $archivedProperty='archived';	//какое свойство объекта означает признак "архивирован"

	/**
	 * @var bool Отключить pjax. Есть проблема, когда Grid работает в режиме Pjax и содержит ссылки, то они по умолчанию
	 * тоже открываются в этом pjax блоке. Сценариев где такое нужно по умолчанию я не нашел, и поэтому по умолчанию
	 * отключаю pjax во всех ссылках на элементы.
	 */
	public $noPjax=true;

	public $static=false;
	/** @var bool Пропустить проверку обратных связей и удаление у отдельной ссылки. */
	public $noDelete=false;
	public $noUpdate=false;
	public $noSpaces=false;	//убирать пробелы перед редактированием и корзиной (в monospace выглядит стремно)
	public $modal=false;	//редактировать в модальном окне

	/**
	 * @var $model \app\models\base\ArmsModel|HistoryModel
	 */
	public $model=null;		//модель на которую делаем ссылку
	public $links=null;		//имена полей обратных ссылок (кто ссылается на этот объект), чтобы понять можно ли его удалить или нет

	public $name=null;		//подмена имени объекта
	public $namePrefix='';	//префикс имени объекта
	public $nameSuffix='';	//постфикс имени объекта

	public $controller;

	public $url;			//ссылка куда переходить по клику
	public $ttipUrl;		//ссылка что показывать в тултипе
	public $deleteUrl;		//как удалять
	public $updateUrl;		//как обновлять

	public $cssClass=null;
	public $hrefOptions=[];


	private $samePage=false;//признак того что элемент отображается на той же странице куда ведет ссылка
	private $sameOrigin=true;//признак что запрос прилетел с нашего же сайта (данные могут подтягиваться и в другой сайт AJAX-ом)
	private $itemId=null;	//id модели (для ссылки копирования)

	public function init()
	{
		parent::init();
		$id=null;

		if (is_object($this->model)) {
			$id=$this->model->id;
			if ($this->model instanceof HistoryModel) {
				//для объектов класса истории ID Это мастер_ид
				$id=$this->model->master_id;
				$this->noDelete=true;	//также отключаем удаление (особенно поиск рекурсивных ссылок в нем)
				$this->noUpdate=true;	//и редактирование
			}
		}

		$this->itemId=$id;

		if (!$this->controller && is_object($this->model)) {
			$this->controller= StringHelper::class2Id($this->model->masterClass ?? get_class($this->model));
		}

		//проверяем с нашего ли сайта пришел запрос
		$request = Yii::$app->request;
		$source = $request->headers->get('Origin');

		if ($source === null || $source === 'null' || $source === '') {
    		$source = $request->referrer;
		}


		if ($source) {
			$sourceOrigin = Url::normailzeDomain($source);
    		$projectOrigin = Url::normailzeDomain($request->hostInfo);

      		if ($sourceOrigin !== null && $projectOrigin !== null) {
        		$this->sameOrigin = ($sourceOrigin === $projectOrigin);
        	}
		}


		//все маршруты строим абсолютными ('//'): виджет рендерится и внутри модулей
		//(schedules), где относительный 'comps/ttip' превратился бы в 'schedules/comps/ttip' (404)
		if (!isset($this->url) && $this->controller && $id) {
			$this->url=Url::to(['//'.$this->controller.'/view','id'=>$id]);
			$this->samePage=(
				is_object(Yii::$app->controller)
				&&
				(
					Yii::$app->controller->route==$this->controller.'/view'
					||
					Yii::$app->controller->route==$this->controller.'/ttip'
				)
				&&
				$request->get('id')==$id
			);
		} elseif (is_array($this->url)) {
			$this->url=Url::to($this->url);
		}

		if (!isset($this->ttipUrl) && $this->controller && $id) {
			$this->ttipUrl=$this->model instanceof HistoryModel?
				Url::to(['//'.$this->controller.'/ttip','id'=>$id,'timestamp'=>$this->model->updated_at]):
				Url::to(['//'.$this->controller.'/ttip','id'=>$id]);
		}

		if (!isset($this->updateUrl) && $this->controller && $id) {
			$this->updateUrl=Url::to(['//'.$this->controller.'/update','id'=>$id]);
		}

		// Проверка связей начинается уже в DeleteObjectWidget::init().
		if (self::$deleteDisabled) $this->noDelete=true;
		if (!$this->noDelete && !isset($this->deleteUrl) && $this->controller && $id) {
			$this->deleteUrl=Url::to(['//'.$this->controller.'/delete','id'=>$id]);
		}

		try {
			$this->samePage=$this->samePage || Yii::$app->request->url==$this->url;
		} catch (\yii\base\InvalidConfigException $e) {
			//вне web-запроса (консоль, тесты) текущего URL нет - мы точно не "на той же странице"
		}

		if (is_null($this->name) && is_object($this->model)) {
			$this->name = $this->model->name;
		}
		$this->name=$this->namePrefix.
			Html::tag('span',$this->name,['class'=>'item-name'])
			.$this->nameSuffix;

		if (!isset($this->archived) && is_object($this->model) && $this->archivedProperty) {
			$archivedProperty = $this->archivedProperty;
			$this->archived = $this->model->hasProperty($archivedProperty) ? $this->model->$archivedProperty : false;
		}

		if (is_null($this->cssClass) && $this->archived)
			$this->cssClass='text-reset';


		$this->hrefOptions['class']=$this->cssClass;
		if (!$this->samePage) {
			$this->hrefOptions['qtip_ajxhrf']=$this->ttipUrl;
			$this->hrefOptions['qtip_side']='top,bottom,right,left';
		}

		if ($this->noPjax) $this->hrefOptions['data']=['pjax'=>0];

	}

	public function run()
	{
		$space=$this->noSpaces?'':' ';
		if (!$this->static&&!$this->noDelete) {
			$deleteObject=$space.DeleteObjectWidget::widget([
					'model'=>$this->model,
					'deleteHint'=>$this->deleteHint,
					'undeletableMessage'=>$this->undeletableMessage,
					'confirmMessage'=>$this->confirmMessage,
					'hideUndeletable'=>$this->hideUndeletable,
					'links'=>$this->links,
					'url'=>$this->deleteUrl,
					'options'=>array_merge($this->hrefOptions,[
						'cssClass'=>$this->cssClass,
						'data'=>$this->noPjax?['pjax'=>0]:[],
					]),
				]);
		} else $deleteObject='';

		//если мы уже на этой странице, то не делаем ссылки
		return (
				$this->samePage && $this->sameOrigin?
				Html::tag('span',$this->name,$this->hrefOptions)
				:
				Html::a($this->name,$this->url,$this->hrefOptions)
			).(
				!$this->static&&!$this->noUpdate?
					$space.UpdateObjectWidget::widget([
						'model'=>$this->model,
						'updateHint'=>$this->updateHint,
						'modal'=>$this->modal,
						'url'=>$this->updateUrl,
						'options'=>array_merge($this->hrefOptions,[
							'cssClass'=>$this->cssClass,
							'data'=>$this->noPjax?['pjax'=>0]:[],
						]),
					])
				:''
			).$deleteObject;
	}
}
