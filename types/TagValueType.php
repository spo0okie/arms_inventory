<?php

namespace app\types;

use app\models\base\ArmsModel;
use app\models\SoftTagDecision;
use app\models\SoftVersionTagRule;
use yii\helpers\Html;
use yii\web\View;

/** Человекочитаемые значения полей тегирования в карточках и таблицах истории. */
class TagValueType extends StringType
{
	/** Сохраняет исходное значение для неизвестных кодов и устаревших условий. */
	public function renderOutput(View $view, ArmsModel $model, string $attribute, array $options = []): mixed
	{
		$value = $model->$attribute;
		if ($attribute === 'status') return Html::encode(SoftTagDecision::STATUSES[$value]['label'] ?? $value);
		if ($attribute === 'status_set') return Html::encode(SoftTagDecision::SETS[$value] ?? $value);

		// Для сравнения важен формат каждой редакции, включая предыдущую.
		$rule = new SoftVersionTagRule(['format'=>$model->format, 'conditions'=>$model->conditions]);
		if ($attribute === 'format') return Html::encode($rule->formatLabel);
		return Html::encode($rule->conditionError() ? $value : implode(', ', $rule->conditionLabels()));
	}
}
