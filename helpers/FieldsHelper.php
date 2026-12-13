<?php


namespace app\helpers;


use app\components\assets\FieldsHelperAsset;
use app\components\AttributeTooltip;
use app\models\base\ArmsModel;
use Exception;
use kartik\date\DatePicker;
use kartik\markdown\MarkdownEditor;
use yii\base\Model;
use yii\bootstrap5\ActiveForm;
use kartik\select2\Select2;
use yii\helpers\Html;
use yii\helpers\Inflector;
use yii\helpers\Url;
use yii\web\JsExpression;


class FieldsHelper
{

	/**
	 * Формирует поля для options=>[] для всплывающей подсказки у label
	 * @param string $title
	 * @param string $text
	 * @return array|string[]
	 */
	public static function toolTipOptions(string $title, string $text) {
		return $text?[
			'qtip_ttip'=>'<div class="card">'.
				'<div class="card-header">'.$title.'</div>'.
				'<div class="card-body">'.
				'<p class="card-text">'.$text.'</p>'.
				'</div>'.
				'</div>',
			'qtip_side'=>'top,bottom,right,left',
			'qtip_theme'=>'tooltipster-shadow tooltipster-shadow-infobox'
		]:[];
	}
	
	/**
	 * Вырезает и возвращает значение из массива
	 * @param      $options
	 * @param      $option
	 * @param null $default
	 * @return mixed|null
	 */
	public static function cutSingleOption(&$options,$option,$default=null) {
		if (!isset($options[$option])) return $default;
		$result=$options[$option];
		unset($options[$option]);
		return $result;
	}
	
	public static function cutHint(&$options) {
		return static::cutSingleOption($options,'classicHint',false);
	}
	
	public static function cutHintOptions(&$options) {
		return static::cutSingleOption($options,'classicHintOptions',[]);
	}
	
	public static function cutItemsHintsOptions(&$options,$attr) {
		
		$itemsHintsUrl=static::cutSingleOption($options,'itemsHintsUrl','');
		if (strlen($hintModel=static::cutSingleOption($options,'hintModel',''))) {
			$itemsHintsUrl=Url::to([Inflector::camel2id($hintModel).'/ttip','q'=>'dummy']);
		} elseif ($itemsHintsUrl=='auto') {
			//если выставлено в авто, вытаскиваем ссылку к тултипу исходя из имени поля
			$hintModelTokens=explode('_',$attr);
			if ($hintModelTokens[count($hintModelTokens)-1] == 'id' || $hintModelTokens[count($hintModelTokens)-1] == 'ids') {
				unset($hintModelTokens[count($hintModelTokens)-1]);
			}
			$hintModel=implode('-',$hintModelTokens);
			$itemsHintsUrl=Url::to([$hintModel.'/ttip','q'=>'dummy']);
		}
		
		return $itemsHintsUrl;
	}
	
	public static function labelOption($model,$attr,$options) {
		$label=static::cutSingleOption($options,'label');
		$hint=static::cutSingleOption($options,'hint');
		if (empty($label)) $label=$model->getAttributeLabel($attr);
		if (!$label) return null;
		//тултип собирает единый сборщик (ui-sources.md §0.1),
		//подача - иконка «?» рядом с label (тултип висит на ней), label-опции чистые
		$tooltip=AttributeTooltip::build($model,$attr,AttributeTooltip::MODE_FORM,$label,$hint?:null);
		if (!$tooltip) return [$label,[]];
		return [
			$label.' '.AttributeTooltip::icon($tooltip),
			[]
		];
	}
	
	/**
	 * @param ActiveForm $form
	 * @param Model  $model
	 * @param string     $attr
	 * @param array      $options
	 * @return mixed
	 * @throws Exception
	 */
	public static function Select2Field(ActiveForm $form, Model $model, string $attr, $options=[]) {
		$hint=static::cutHint($options);
		$hintOptions=static::cutHintOptions($options);
		[$label,$labelOptions]=static::labelOption($model,$attr,$options);
		$pluginOptions=['allowClear' => true];
		
		$itemsHintsUrl=static::cutItemsHintsOptions($options,$attr);
		
		if (strlen($itemsHintsUrl)) {
			FieldsHelperAsset::register($form->view);
			$pluginOptions['templateResult']=new JsExpression('function(item){return formatSelect2ItemHint(item,"'.$itemsHintsUrl.'")}');
			$pluginOptions['templateSelection']=new JsExpression('function(item){return formatSelect2ItemHint(item,"'.$itemsHintsUrl.'")}');
			$pluginOptions['escapeMarkup']=new JsExpression('function(m) { return m; }');
			if (ArrayHelper::getTreeValue($options,['pluginOptions','multiple'],false))
				$pluginOptions['selectionAdapter']=new JsExpression('$.fn.select2.amd.require("QtippedMultipleSelectionAdapter")');
			else
				$pluginOptions['selectionAdapter']=new JsExpression('$.fn.select2.amd.require("QtippedSingleSelectionAdapter")');
			
		}
		$placeholder='Начните набирать для поиска';
		if ($model->hasMethod('getAttributePlaceholder')) {
			/** @var ArmsModel $model */
			$placeholder=$model->getAttributePlaceholder($attr);
		}
		return $form
			->field($model, $attr)
			->widget(Select2::class, ArrayHelper::recursiveOverride([
				'options'=>[
					'placeholder'=>$placeholder,
				],
				'toggleAllSettings'=>['selectLabel' => null],
				'pluginOptions' => $pluginOptions
			],$options)
			)
			->label($label,$labelOptions)
			->hint($hint,$hintOptions);
	}
	
	/**
	 * @param ActiveForm $form
	 * @param Model $model
	 * @param string $attr
	 * @param array $options
	 * @return mixed
	 */
	public static function TextAutoresizeField(ActiveForm $form, Model $model, string $attr, $options=[]) {
		$hint=static::cutHint($options);
		$hintOptions=static::cutHintOptions($options);
		[$label,$labelOptions]=static::labelOption($model,$attr,$options);
		$options= ArrayHelper::recursiveOverride([
			'lines'=>1
		],$options);

		$lines=$options['lines'];
		unset($options['lines']);
		
		$fieldId=strtolower(\yii\helpers\StringHelper::basename($model::className()).'-'.$attr);
		$form->view->registerJs("$('#$fieldId').autoResize({extraSpace:25,minLines:$lines}).trigger('change.dynSiz');");
		return $form->field($model, $attr)
			->textarea(['rows' => max($lines, count(explode("\n",$model->$attr??'')))])
			->label($label,$labelOptions)
			->hint($hint,$hintOptions);
	}
	
	/**
	 * @param ActiveForm $form
	 * @param Model $model
	 * @param string $attr
	 * @param array $options
	 * @return mixed
	 */
	public static function TextInputField(ActiveForm $form, Model $model, string $attr,$options=[]) {
		$hint=static::cutHint($options);
		$hintOptions=static::cutHintOptions($options);
		[$label,$labelOptions]=static::labelOption($model,$attr,$options);
		return $form
			->field($model, $attr)
			->textInput(ArrayHelper::recursiveOverride([
				'maxlength'=>true
			],$options))
			->label($label,$labelOptions)
			->hint($hint,$hintOptions);
	}
	
	/**
	 * @param ActiveForm $form
	 * @param Model $model
	 * @param string $attr
	 * @param array $options
	 * @return mixed
	 */
	public static function CheckboxField(ActiveForm $form, Model $model, string $attr, $options=[]) {
		$hint=static::cutHint($options);
		$hintOptions=static::cutHintOptions($options);
		[$label,$labelOptions]=static::labelOption($model,$attr,$options);
		return $form
			->field($model, $attr)->checkbox($options)
			->label($label,$labelOptions)
			->hint($hint,$hintOptions);
	}
	
	/**
	 * @param ActiveForm $form
	 * @param Model $model
	 * @param string $attr
	 * @param array $options
	 * @return mixed
	 */
	public static function CheckboxListField(ActiveForm $form, Model $model, string $attr, $options=[]) {
		$hint=static::cutHint($options);
		$hintOptions=static::cutHintOptions($options);
		[$label,$labelOptions]=static::labelOption($model,$attr,$options);
		$options= ArrayHelper::recursiveOverride([
			'class'=>"card d-flex flex-wrap flex-row pt-2 pb-1",
			'itemOptions'=>[
				'class'=>'p-2'
			],
		],$options);
		$items=$options['data'];
		unset ($options['data']);
		//https://www.yiiframework.com/doc/api/2.0/yii-helpers-basehtml#activeCheckboxList()-detail -->
		return $form
			->field($model, $attr)->checkboxList(
				$items,$options
			)
			->label($label,$labelOptions)
			->hint($hint,$hintOptions);
	}
	
	/**
	 * @param ActiveForm $form
	 * @param Model  $model
	 * @param string     $attr
	 * @param array      $options
	 * @return mixed
	 * @throws Exception
	 */
	public static function MarkdownField(ActiveForm $form, Model $model, string $attr,$options=[])
	{
		$hint=static::cutHint($options);
		$hintOptions=static::cutHintOptions($options);
		[$label,$labelOptions]=static::labelOption($model,$attr,$options);
		return $form
			->field($model, $attr)
			->widget(MarkdownEditor::class,
				ArrayHelper::recursiveOverride([
					'showExport'=>false,
					'footer'=>'<div class = "btn-toolbar pull-right float-right me-2">{buttons}</div>'
						.'<div class="kv-md-hint">{message}</div>'.
						'<div class="clearfix"></div>',
					'footerOptions'=>['class' => 'kv-md-footer d-flex'],
				],$options)
			)
			->label($label,$labelOptions)
			->hint($hint,$hintOptions);
	}
	
	/**
	 * @param ActiveForm $form
	 * @param Model  $model
	 * @param string     $attr
	 * @param array      $options
	 * @return mixed
	 * @throws Exception
	 */
	public static function DateField(ActiveForm $form, Model $model, string $attr, $options=[])
	{
		$hint=static::cutHint($options);
		$hintOptions=static::cutHintOptions($options);
		
		[$label,$labelOptions]=static::labelOption($model,$attr,$options);
		return $form
			->field($model, $attr)
			->widget(DatePicker::class, ArrayHelper::recursiveOverride([
				'options' => ['placeholder' => 'Введите дату ...'],
				'pluginOptions' => [
					'autoclose'=>true,
					'weekStart' => '1',
					'format' => 'yyyy-mm-dd'
				]
			],$options))
			->label($label,$labelOptions)
			->hint($hint,$hintOptions);
	}
	

	
	/**
	 * Готовит для DynaGrid итог денежной колонки по строкам текущей страницы.
	 * @param string $field Поле суммы в строке.
	 * @param string $currencyId Путь к ключу валюты, в том числе через связанный объект.
	 * @param bool $hideZero Скрыть взаимно погасившиеся суммы в документах.
	 */
	public static function moneyFooter(string $field,string $currencyId='currency_id',bool $hideZero=false): \Closure
	{
		return static function(array $rows) use ($field,$currencyId,$hideZero): string {
			$totals=$symbols=[];
			foreach ($rows as $row) {
				$amount=$row->$field;
				if (!$amount) continue;
				// Символы могут совпадать у разных валют. Справочник уже загружен вместе со строками.
				$id=ArrayHelper::getValue($row,$currencyId);
				$totals[$id]=($totals[$id]??0)+$amount;
				$symbols[$id]??=Html::encode($row->currency->symbol??'');
			}
			// Одинаковый порядок валют для стоимости и НДС независимо от сортировки строк.
			ksort($totals);
			$lines=[];
			foreach ($totals as $id=>$total) {
				if ($hideZero && !$total) continue;
				$lines[]=number_format($total,2,'.','&nbsp;').$symbols[$id];
			}
			return $lines ? 'На странице<br>'.implode('<br>',$lines) : '';
		};
	}

	/**
	 * Добавляет колонки связанного объекта к колонкам строки грида.
	 * Обработчики ячейки получают один объект, preparePage — объекты текущей страницы.
	 * Фильтры и действия строки задаёт принимающая таблица.
	 * @param array $columns Колонки строки, например привязки лицензии.
	 * @param string $field Путь к связанному объекту.
	 * @param array $fieldColumns Колонки связанной модели.
	 * @return array
	 */
	public static function addFieldColumns(array $columns, string $field, array $fieldColumns): array
	{
		foreach ($fieldColumns as $column=>$options) {
			if (is_numeric($column)) {
				$column=$options;
				$options=[];
			}
			// Явно заданная модель подписи по-прежнему видит свой локальный атрибут.
			if (isset($options['model'])) {
				$options['modelAttribute'] ??= $options['attribute'] ?? $column;
			} elseif (isset($options['modelAttribute'])) {
				$options['modelAttribute']=$field.'.'.$options['modelAttribute'];
			}
			if (isset($options['attribute'])) $options['attribute']=$field.'.'.$options['attribute'];
			if (is_string($options['value'] ?? null)) $options['value']=$field.'.'.$options['value'];

			// Формат, подпись и строковые пути могут совпадать с именами функций PHP.
			foreach (['value'=>null, 'contentOptions'=>[]] as $param=>$empty) {
				$render=$options[$param] ?? null;
				if (is_string($render) || !is_callable($render)) continue;
				$options[$param]=static function ($row) use ($field,$render,$empty) {
					$object=ArrayHelper::getValue($row,$field);
					return $object===null ? $empty : $render($object);
				};
			}
			if (isset($options['preparePage'])) {
				$prepare=$options['preparePage'];
				$options['preparePage']=static function (array $rows) use ($field,$prepare) {
					$objects=array_filter(ArrayHelper::getColumn($rows,$field));
					if ($objects) $prepare(array_values($objects));
				};
			}
			// Внешняя модель поиска может не поддерживать фильтр связанной модели.
			unset($options['filterAttribute'],$options['filterType'],$options['filterWidgetOptions']);
			$options['filter']=false;
			$columns[$field.'.'.$column]=$options;
		}
		return $columns;
	}
}
