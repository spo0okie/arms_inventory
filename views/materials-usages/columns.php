<?php

use app\components\widgets\page\ModelWidget;
use app\models\MaterialsUsages;
use yii\helpers\Html;

/* @var $this yii\web\View */

// Стоимость и НДС используют один формат и считаются отдельно для каждой валюты.
$moneyColumn=static function(string $field): array {
	$format=static fn($amount,$symbol)=>number_format($amount,2,'.','&nbsp;').Html::encode($symbol);
	return [
		'contentOptions'=>['class'=>'text-right'],
		'footerOptions'=>['class'=>'text-right'],
		'value'=>static fn(MaterialsUsages $usage)=>$usage->$field
			? $format($usage->$field,$usage->currency->symbol??'') : '',
		'footer'=>static function(array $rows) use ($field,$format): string {
			$totals=[];
			$symbols=[];
			// Строки уже отобраны и разбиты на страницы. Символы берём из загруженных связей.
			foreach ($rows as $usage) {
				/** @var MaterialsUsages $usage */
				$amount=$usage->$field;
				if (!$amount) continue;
				$id=$usage->material->currency_id;
				$totals[$id]=($totals[$id]??0)+$amount;
				$symbols[$id]=$usage->currency->symbol??'';
			}
			$lines=[];
			foreach ($totals as $id=>$total) $lines[]=$format($total,$symbols[$id]);
			return $lines ? 'На странице<br>'.implode('<br>',$lines) : '';
		},
	];
};

return [
	'place'=>[
		'value'=>fn(MaterialsUsages $usage)=>$usage->material?->place?->renderItem($this,['full'=>true]),
	],
	'material'=>[
		'value'=>static fn(MaterialsUsages $usage)=>ModelWidget::widget(['model'=>$usage->material,'options'=>['from'=>false]]),
	],
	'count'=>[
		'format'=>'text',
		'value'=>static fn(MaterialsUsages $usage)=>$usage->count.' '.($usage->material->type->units??'type_error'),
	],
	'cost'=>$moneyColumn('cost'),
	'charge'=>$moneyColumn('charge'),
	'to'=>[
		'value'=>fn(MaterialsUsages $usage)=>$usage->renderItem($this,['to'=>true]),
	],
	'date',
];


