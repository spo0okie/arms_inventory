<?php

namespace app\components\gridColumns;

use app\components\ModelFieldWidget;
use app\helpers\ArrayHelper;
use kartik\grid\DataColumn;
use yii\helpers\Html;

/** Вывод атрибута в таблице с сохранением разметки ModelFieldWidget. */
class DefaultColumn extends DataColumn
{
	/** В управляемой колонке высотой ячейки распоряжается таблица. */
	public function renderDataCell($model, $key, $index)
	{
		$cellOptions = $this->fetchContentOptions($model, $key, $index);

		//CSS-класс ячейки забираем до фильтрации: 'class' - не свойство виджета
		//и отсеется, а он несет подсветку ячейки (table-warning в журнале истории)
		$cellClass = $cellOptions['class'] ?? '';

		//убираем все свойства, которые не относятся к нашему рендеру
		$cellOptions = array_filter($cellOptions,
			fn($key) => property_exists(ModelFieldWidget::class, $key),
			ARRAY_FILTER_USE_KEY
		);

		$options=ArrayHelper::recursiveOverride([
			'model'=>$model,
			'field'=>$this->attribute,
			'item_options'=>[
				'static_view'=>true,
			],
			'card_options'=>[
				'cardClass' => 'p-1 text-wrap '.$cellClass,
				'outerTag' => 'td',
			],
			'show_empty'=>true,
			'title'=>false
		],$cellOptions);

		//класс колонки <attr>_col обязан дойти до ячейки всегда: когда contentOptions —
		//замыкание (или переопределяет cardClass), дефолт из DynaGridWidget::defaultColumn
		//теряется, а по нему колонки адресуются из CSS (AccessLevelSwitchWidget)
		$columnClass=str_replace('-','_',(string)$this->attribute).'_col';
		$cardClass=(string)($options['card_options']['cardClass']??'');
		if (!preg_match('/(^|\s)'.preg_quote($columnClass,'/').'(\s|$)/',$cardClass))
			$options['card_options']['cardClass']=trim($cardClass.' '.$columnClass);

		if (isset($this->headerOptions['data-wrap-mode'])) {
			$options['card']=false;
			$options['gridItems']=!empty($this->headerOptions['data-wrap-list']);
			// Вложенное поле выводится на своей модели, в том числе через её загрузчик *_ids.
			if (($pos=strrpos($this->attribute,'.'))!==false) {
				$options['model']=ArrayHelper::getValue($model,substr($this->attribute,0,$pos));
				$options['field']=substr($this->attribute,$pos+1);
			}
			$content=$options['model'] ? ModelFieldWidget::widget($options) : '';
			return Html::tag('td',$content,['class'=>$options['card_options']['cardClass']]);
		}
		return ModelFieldWidget::widget($options);

	}
	
}
