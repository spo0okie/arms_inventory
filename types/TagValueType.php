<?php

namespace app\types;

use app\models\base\ArmsModel;
use app\models\SoftVersionTagRule;
use yii\helpers\Html;
use yii\web\View;

/** Формат и условия правила тегирования в таблице истории. */
class TagValueType extends StringType
{
	/** Сохраняет исходное значение для неизвестных кодов и устаревших условий. */
	public function renderOutput(View $view, ArmsModel $model, string $attribute, array $options = []): mixed
	{
		$value = $model->$attribute;

		// Для сравнения важен формат каждой редакции, включая предыдущую.
		$rule = new SoftVersionTagRule(['format'=>$model->format, 'conditions'=>$model->conditions]);
		if ($attribute === 'format') return Html::encode($rule->formatLabel);
		return Html::encode($rule->conditionError() ? $value : implode(', ', $rule->conditionLabels()));
	}
}
