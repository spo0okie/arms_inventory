<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $model app\models\Techs */

// В ячейке показываем только заполненные номера, в подсказке поясняем оба поля.
$sn = Html::encode($model->sn ?? '');
$invNum = Html::encode($model->inv_num ?? '');
$tokens = array_filter([$sn, $invNum], 'strlen');
if ($tokens) {
	$ttip = 'Серийный номер: '.($sn !== '' ? $sn : 'отсутствует').
		'<br />Инвентарный номер (бухг.): '.($invNum !== '' ? $invNum : 'отсутствует');
	echo Html::tag('span', implode(', ', $tokens), ['qtip_ttip' => $ttip]);
}
