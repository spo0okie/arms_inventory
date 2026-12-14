<?php

namespace app\components\gridColumns;

use app\helpers\ArrayHelper;
use Closure;
use kartik\grid\DataColumn;
use yii\helpers\Html;

/** Выводит шаблон item модели, которой принадлежит атрибут колонки. */
class ItemColumn extends DataColumn
{
	
	/** Оформление ячейки получает исходную строку таблицы. */
	public function renderDataCell($model, $key, $index)
	{
		if ($this->contentOptions instanceof Closure) {
			$options = call_user_func($this->contentOptions, $model, $key, $index, $this);
		} else {
			$options = $this->contentOptions;
		}
		
		$options=ArrayHelper::recursiveOverride(['class'=>'text-wrap'], $options);
		
		return Html::tag('td', $this->renderDataCellContent($model, $key, $index), $options);
	}
	
	/** Для пути вида object.shortName выводим объект, сохраняя ключ строки привязки. */
	public function renderDataCellContent($model, $key, $index)
	{
		$separator=strrpos($this->attribute??'','.');
		if ($separator!==false) {
			// Ссылка могла остаться после удаления объекта.
			$model=ArrayHelper::getValue($model,substr($this->attribute,0,$separator));
			if ($model===null) return '';
		}
		if ($this->options instanceof Closure) {
			$options = call_user_func($this->options, $model, $key, $index, $this);
		} else {
			$options = $this->options;
		}
		
		$options['model']=$model;
		/** @var \app\models\base\ArmsModel $model */
		return $model->renderItem($this->grid->view, $options);
	}
	
}
