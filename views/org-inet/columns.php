<?php

use app\components\gridColumns\ItemColumn;
use app\components\ListObjectsWidget;
use app\models\Contracts;
use app\models\OrgInet;
use yii\helpers\Html;

/** @var yii\web\View $this */
return OrgInet::withGridRelations([
	'name'=>['class'=>ItemColumn::class],
	'places_id'=>['contentOptions'=>['item_options'=>['short'=>true],'message_on_empty'=>'- отсутствует -']],
	// Именованная колонка остаётся перед услугой и наследует режим списка связей.
	'networks_ids'=>[
		'attribute'=>'networks_ids',
		'preparePage'=>static fn($rows)=>OrgInet::loadRelatedModels($rows,'networks.segment.marker'),
	],
	'services_id'=>['contentOptions'=>['item_options'=>['static_view'=>false],'message_on_empty'=>'- отсутствует -']],
	'account'=>[
		'preparePage'=>static fn($rows)=>OrgInet::loadRelatedModels($rows,'service.contracts.successor'),
		// Номер лицевого счёта ведёт к первому договору услуги, если он есть.
		'value'=>function (OrgInet $line) {
			$contract=$line->service?->contracts[0]??null;
			$account=isset($line->account) ? Html::encode($line->account) : null;
			return $contract?->renderItem($this,['name'=>$account,'static_view'=>true])??$account;
		},
	],
	'cost',
	'charge',
	'totalUnpaid'=>[
		'preparePage'=>static fn($rows)=>Contracts::loadGridPayments(OrgInet::loadRelatedModels($rows,'service.contracts')),
		'wrapMode'=>'list',
		'value'=>static function (OrgInet $line) {
			$service=$line->service;
			$totals=$service?->totalUnpaid;
			if (!$totals) return null;
			// Суммы остаются раздельными по валютам, срок общий для всей задолженности.
			$items=[];
			foreach ($totals as $currency=>$amount) $items[]=$amount.$currency;
			$items[]=floor((time()-strtotime($service->firstUnpaid))/86400).' дней';
			return ListObjectsWidget::grid($items);
		},
	],
	'comment',
]);
