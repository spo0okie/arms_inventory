<?php

namespace app\components\Forms;

use Yii;
use app\components\formInputs\DokuWikiEditor;
use app\components\formInputs\TextAutoResizeWidget;
use app\components\Forms\assets\Select2FieldAsset;
use app\components\AttributeTooltip;
use app\controllers\ArmsBaseController;
use app\helpers\ArrayHelper;
use app\helpers\StringHelper;
use app\models\base\ArmsModel;
use kartik\datecontrol\DateControl;
use kartik\select2\Select2;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\web\JsExpression;

/**
 * @property ArmsModel $model
 */
class ActiveField extends \yii\bootstrap5\ActiveField
{
	/**
	 * @var string Название поля для label
	 */
	private $labelText;

	/**
	 * @var string Подсказка для нашего label
	 */
	private $hintText;

	/**
	 * @var bool тултип label явно отключен через hint(false)
	 */
	private $hintDisabled=false;

	/**
	 * В отличие от родительского метода тут не происходит рендер
	 * Только фиксируем (в $this->labelText) какой текст надо использовать для label
	 * @param $label
	 * @param $options
	 * @return $this|ActiveField
	 */
	public function label($label = null, $options = []): \yii\bootstrap5\ActiveField
	{
		if ($label === false) {
			$this->labelText = '';
			$this->enableLabel = false;
			return $this;
		}

		if (is_null($label))
			$this->labelText = $this->model->getAttributeLabel($this->attribute);
		else
			$this->labelText = $label;

		$this->enableLabel = true;
		$this->labelOptions = array_merge($this->labelOptions, $options);

		return $this;
	}

	/**
	 * В отличие от родительского метода тут не происходит рендер
	 * Только фиксируем (в $this->parts['{hint}']), какой текст надо использовать для hint
	 * @param $hint
	 * @param $options
	 * @return $this|ActiveField
	 */
	public function hint($hint = null, $options = [])
	{
		if ($hint === false) {
			$this->hintText = '';
			$this->hintDisabled = true;
			return $this;
		}

		if (is_null($hint))
			$this->hintText = $this->model->getAttributeHint($this->attribute);
		else
			$this->hintText = $hint;


		//Если честно, непонятно что с этим делать. Как-то потом учесть может?
		$this->hintOptions = array_merge($this->hintOptions, $options);

		return $this;
	}

	/**
	 * Метод, чтобы прикрутить классическую подсказку после input
	 * @param $hint
	 * @param $options
	 * @return ActiveField
	 */
	public function classicHint ($hint = false, $options = [])
	{
		if ($hint === null) {
			$hint=($this->model->getAttributeData($this->attribute)['classicHint'])??false;
		}
		return parent::hint($hint,$options);
	}

	/**
	 * Это вызывается при рендере input.
	 * Тут мы всовываем всю магию по засовыванию подсказок в label
	 * @return $this
	 */
	protected function renderLabelParts(?string $label = null, array $options = []):void
	{
		//если у нас не вызывался метод label() или hint(), то вызываем их
		if (is_null($this->labelText)) $this->label();
		if (is_null($this->hintText)) $this->hint();

		//нет label - не рендерим его
		if (!$this->labelText) {
			$this->parts['{label}'] = '';
			$this->parts['{beginLabel}'] = '';
			$this->parts['{labelTitle}'] = '';
			$this->parts['{endLabel}'] = '';
			return;
		}

		$label = $this->labelText;
		//тултип собирает единый сборщик (ui-sources.md §0.1): смысл + формат типа
		//+ переходы на подробные страницы. hint(false) отключает тултип целиком.
		$tooltip = $this->hintDisabled? null : AttributeTooltip::build(
			$this->model,
			$this->attribute,
			AttributeTooltip::MODE_FORM,
			$this->labelText,
			$this->hintText?:null
		);
		if ($tooltip) {
			//иконка «?» рядом с label: тултип и pin-поведение висят на ней,
			//сам label остаётся чистым (единая подача - AttributeTooltip::icon)
			$label .= ' '.AttributeTooltip::icon($tooltip);
		}


		//рендерим части для bootsrap5 шаблона через родительский метод
		//(они используются только при специальных template)
		parent::renderLabelParts($label,$this->labelOptions);
		//Собираем вместе label из bootstrap5 частей, т.к. мы его не рендерили методе label (как сделано у родителя)
		$this->parts['{label}']=strtr('{beginLabel}{labelTitle}{endLabel}',$this->parts);
	}

	/**
	 * Добавляет авторесайз к обычному textarea
	 * @param $options
	 * @return ActiveField
	 */
	public function textAutoresize ($options = ['rows'=>4])
	{

		return $this->widget(TextAutoResizeWidget::class,$options);
	}


	/**
	 * Выводит выпадающий список с возможностью поиска
	 * поле multiple (если не указано) определяется автоматически на основании _ids у имени атрибута
	 * @param array $options
	 * @return ActiveField
	 * @throws \yii\base\InvalidConfigException
	 */
	/**
	 * Дополняет варианты выбора текущим значением поля.
	 *
	 * fetchNames() отвечает на вопрос «что можно выбрать ЗАНОВО» и вправе отсекать
	 * объекты (индивидуальные расписания - issue #139 и т.п.). Но уже выбранное
	 * значение обязано остаться среди вариантов: select2 без соответствующего option
	 * рисует поле пустым, и сохранение формы молча обнуляет ссылку (а для
	 * индивидуального расписания это еще и удаление его сборщиком мусора).
	 *
	 * @param array $data варианты [id => имя]
	 * @param string $linkClass класс объектов, на которые ссылается поле
	 * @param mixed $value текущее значение (id или массив id для *_ids)
	 * @return array
	 */
	public static function withCurrentValues(array $data, string $linkClass, $value): array
	{
		$missing=[];
		foreach ((array)$value as $id) {
			if (is_scalar($id) && strlen((string)$id) && !array_key_exists($id,$data)) $missing[]=$id;
		}
		if (!$missing) return $data;

		$pk=$linkClass::primaryKey()[0];
		foreach ($linkClass::find()->where([$linkClass::tableName().'.'.$pk=>$missing])->all() as $item) {
			$data[$item->$pk]=$item->sname;
		}
		return $data;
	}

	public function select2($options=[]) {
		//задаем параметры select2 по умолчанию, также допускаем передачу их через опции (а не через pluginOptions)
		$pluginOptions=array_merge([
			'allowClear' => ArrayHelper::remove($options,'allowClear',true),
			'multiple' => ArrayHelper::remove($options,'multiple', StringHelper::endsWith($this->attribute,'_ids')),
		],$options['pluginOptions']??[]);

		//ищем на какую модель ссылается атрибут
		$linkClass=ArrayHelper::remove($options,'linkModel','');
		$fetchNamesParams = [];

		//если не передали через опции виджета, то смотрим через схему связей модели
		if (!$linkClass && $this->model instanceof ArmsModel) {
			$linkClass=$this->model->attributeLinkClass($this->attribute);
			$fetchNamesParams = $this->model->attributeLinkSchema($this->attribute)['fetchNamesParams'] ?? [];
		}

		//выбор цветового маркера: варианты рисуются сразу в целевой раскраске (issue #141)
		$markersSelect=$linkClass===\app\models\Markers::class;

		if (!isset($options['data']) && $linkClass && method_exists($linkClass, 'fetchNames')) {
			//если не передали данные, то пробуем получить их из модели
			if ($markersSelect) {
				//маркеры вместе со стилями option'ов (data-marker-style)
				[$options['data'],$optionAttrs]=\app\models\Markers::fetchSelectData();
				if (count($optionAttrs)) $options['options']['options']=$optionAttrs;
			} else {
				$options['data']=static::withCurrentValues(
					$linkClass::fetchNames(...$fetchNamesParams),
					$linkClass,
					Html::getAttributeValue($this->model,$this->attribute)
				);
			}
		}

		//проверяем есть ли у нас в опциях itemsHintsUrl
		$itemsHintsUrl = ArrayHelper::remove($options, 'itemsHintsUrl', 'auto');

		//если стоит авто (по умолчанию)
		if ($itemsHintsUrl=='auto') {
			//по умолчанию мы не знаем как найти подсказки
			$itemsHintsUrl='';

			//но если у нас есть модель
			if ($linkClass) {
				/** @var ArmsBaseController $controller */
				if (class_exists($controllerClass= StringHelper::class2Controller($linkClass))) {
					$controller=new $controllerClass(\Yii::$app->id, \Yii::$app);
					$classId=StringHelper::class2id($linkClass);
					if (
						//если метод ttip не заблокирован
						!in_array('ttip', $controller->disabledActions())
						&&
						(//и если у этой модели есть ttip

							file_exists(Yii::getAlias('@app').'/views/'.$classId.'/card.php')
							||
							file_exists(Yii::getAlias('@app').'/views/'.$classId.'/ttip.php')
						)
					) {
						//то строим ссылку
						$itemsHintsUrl = Url::to([ $classId. '/ttip', 'q' => 'dummy']);
					}
				}
			}
		}

		//если надо подтягивать тултипы - регистрируем нужные библиотеки и функции
		if ($itemsHintsUrl || $markersSelect) {
			Select2FieldAsset::register($this->form->view);

			//маркеры рисуются в целевой раскраске (+хинт), остальные - просто с хинтом
			$formatter=$markersSelect?'formatSelect2MarkerItem':'formatSelect2ItemHint';
			$pluginOptions['templateResult']=new JsExpression('function(item){return '.$formatter.'(item,"'.$itemsHintsUrl.'")}');
			$pluginOptions['templateSelection']=new JsExpression('function(item){return '.$formatter.'(item,"'.$itemsHintsUrl.'")}');
			$pluginOptions['escapeMarkup']=new JsExpression('function(m) { return m; }');
			if ($itemsHintsUrl) {
				if ($pluginOptions['multiple']??false)
					$pluginOptions['selectionAdapter']=new JsExpression('jQuery.fn.select2.amd.require("QtippedMultipleSelectionAdapter")');
				else
					$pluginOptions['selectionAdapter']=new JsExpression('jQuery.fn.select2.amd.require("QtippedSingleSelectionAdapter")');
			}
		}

		$placeholder='Начните набирать для поиска';
		if ($this->model->hasMethod('getAttributePlaceholder')) {
			$placeholder=$this->model->getAttributePlaceholder($this->attribute);
		}

		return $this->widget(Select2::class, ArrayHelper::recursiveOverride([
			'options'=>[
				'placeholder'=>$placeholder,
			],
			'toggleAllSettings'=>['selectLabel' => null],
			'pluginOptions' => $pluginOptions,
		],$options));
	}

	/**
	 * Добавлена поддержка placeholder
	 * @param $options
	 * @return $this
	 */
	public function textInput($options=[])
	{
		$placeholder='';
		if ($this->model->hasMethod('getAttributePlaceholder')) {
			$placeholder=$this->model->getAttributePlaceholder($this->attribute);
		}

		return parent::textInput(ArrayHelper::recursiveOverride([
			'placeholder'=>$placeholder,
		],$options));
	}

	/**
	 * Возвращает тип текстового поля у класса (text/markdown/dokuwiki)
	 * @param $class
	 * @param $attribute
	 * @return string
	 */
	public static function textFieldType ($class,$attribute)
	{
		if (isset(\Yii::$app->params['textFields'][StringHelper::className($class).'.'.$attribute]))
			return \Yii::$app->params['textFields'][StringHelper::className($class).'.'.$attribute];

		if (StringHelper::endsWith($attribute,'Recursive')) {
			//если это рекурсивное поле, то смотрим на его базовое поле
			$baseAttribute=substr($attribute,0,strlen($attribute)-strlen('Recursive'));
			if (isset(\Yii::$app->params['textFields'][StringHelper::className($class).'.'.$baseAttribute]))
				return \Yii::$app->params['textFields'][StringHelper::className($class).'.'.$baseAttribute];
		}

		return \Yii::$app->params['textFields']['default'];
	}


	/**
	 * Создает поле ввода текста в зависимости от типа
	 * @param array $options
	 * @return ActiveField
	 * @throws \Exception
	 */
	public function text($options=[])
	{
		$type = self::textFieldType(get_class($this->model), $this->attribute);
		if ($type !== 'dokuwiki') {
			// Справка открывается поверх формы без потери набранного текста.
			$help = Html::a('Как вставить ссылку на объект', ['/docs/page', 'path'=>'types/text.md'], [
				'class'=>'small open-in-modal-form',
			]);
			$this->template = str_replace('{input}', '{input}'.$help, $this->template);
		}
		switch ($type) {
			case 'markdown':
				ArrayHelper::remove($options,'rows');
				//kartik MarkdownEditor не переваривает null-значение (trim(null) deprecated)
				if ($this->model->{$this->attribute}===null) $this->model->{$this->attribute}='';
				return $this->widget(\app\components\formInputs\MarkdownEditorFix::class,array_merge([
					'showExport'=>false,
					'previewAction'=>['/wiki/preview-markdown'],
					'footer'=>false
				],$options));
			case 'dokuwiki':
				ArrayHelper::remove($options,'height');
				return $this->widget(DokuWikiEditor::class,$options);
			default:
				ArrayHelper::remove($options,'height');
				return $this->textAutoresize($options);
		}
	}

	public function checkboxList($items,$options=[]): \yii\bootstrap5\ActiveField
	{
		$options=array_merge([
			'class'=>'card d-flex flex-wrap flex-row pt-2 pb-1',
			'itemOptions'=>['class'=>'p-2'],
		],$options);
		return parent::checkboxList($items,$options);
	}

	public function date($options=[])
	{
		$placeholder='Введите дату ...';
		if ($this->model->hasMethod('getAttributePlaceholder')) {
			$placeholder=$this->model->getAttributePlaceholder($this->attribute);
		}

		return $this->widget(DateControl::class, ArrayHelper::recursiveOverride([
			'options' => ['placeholder' => $placeholder],
			'pluginOptions' => [
				'autoclose'=>true,
				'weekStart' => '1',
				'format' => 'yyyy-mm-dd',
			],
		],$options));
	}

	public function datetime($options=[])
	{
		$placeholder='Введите дату/время ...';
		if ($this->model->hasMethod('getAttributePlaceholder')) {
			$placeholder=$this->model->getAttributePlaceholder($this->attribute);
		}

		return $this->widget(DateControl::class, ArrayHelper::recursiveOverride([
			'options' => [
				'placeholder' => $placeholder,
				'type'=>DateControl::FORMAT_DATETIME,
			],
			'pluginOptions' => [
				'autoclose'=>true,
				'weekStart' => '1',
				'format' => 'yyyy-mm-dd hh:ii',
			],
		],$options));
	}

	public function autoInput()
	{
		if ($this->model->hasMethod('attributeIsLink') && $this->model->attributeIsLink($this->attribute)) {
			return $this->select2();
		}

		if ($this->model->hasMethod('getAttributeTypeClass')) {
			//виджет ввода выбирает сам тип атрибута (см. types/*::renderInput)
			return $this->model->getAttributeTypeClass($this->attribute)->renderInput($this);
		}

		return $this->textInput();

	}

	public function render($content = null): string
	{
		if ($content === null) {
			if (!isset($this->parts['{hint}'])) {
				$this->classicHint(null);
			}
			if (!isset($this->parts['{input}'])) {
				$this->autoInput();
			}
		}
		return parent::render($content);
	}
}
