<?php

use app\helpers\FieldsHelper;
use app\models\Contracts;
use app\models\ContractsStates;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $searchModel app\models\ContractsSearch */

/** Числовые колонки для копирования сохраняют десятичную запятую и не имеют итога. */
$numberColumn=static fn(string $field): array=>[
	'contentOptions'=>['class'=>'contracts-total-column'],
	'footerOptions'=>['class'=>'contracts-total-column'],
	'value'=>static fn(Contracts $row)=>$row->$field ? number_format($row->$field,2,',','') : null,
];

/** Сумму и НДС показываем с валютой документа, взаимно погасившиеся суммы в итоге пропускаем. */
$moneyColumn=static fn(string $field): array=>[
	'contentOptions'=>['class'=>'contracts-total-column'],
	'value'=>static fn(Contracts $row)=>$row->$field
		? number_format($row->$field,2,'.',' ').Html::encode($row->currency->symbol??'') : null,
	'footer'=>FieldsHelper::moneyFooter($field,hideZero:true),
];

/** Способ подсчёта определяет геттер документа, у колонок общее оформление. */
$countColumn=static fn(string $field): array=>[
	'contentOptions'=>['class'=>'contracts-1attach-column'],
	'value'=>$field,
];

$renderer=$this;
// Состав подписи и фильтра определён один раз при поиске документов.
$nameOptions=$searchModel->nameOptions??[];
return [
	'name'=>[
		'value'=>static function(Contracts $data) use ($renderer,$nameOptions) {
			return $renderer->render('/contracts/item',[
				'model'=>$data,
				'name'=>$data->getSname(...$nameOptions),
			]);
		},
	],
	'pay_id',
	'date'=>['value'=>function($data) {return $data->datePart;}],
	'users'=>[
		'contentOptions'=>['item_options'=>['short'=>true],]
	],
	'partners',
	'state_id'=>[
		'filter'=> ContractsStates::fetchNames(),
		'contentOptions' => ['class' => 'contracts-state-column'],
		'value'=>function($data) use ($renderer) {
			return $renderer->render('/contracts/item-state',['model'=>$data]);
		}
	],
	'float_total'=>$numberColumn('total'),
	'float_charge'=>$numberColumn('charge'),
	'total'=>$moneyColumn('total'),
	'charge'=>$moneyColumn('charge'),
	'currency'=>[
		'value'=>static fn(Contracts $row)=>$row->total ? Html::encode($row->currency->symbol??'') : null,
	],
	'attach'=>[
		'contentOptions'=>['class'=>'contracts-attach-column'],
		'value'=>'sAttach',
	],
	'techsCount'=>$countColumn('techsCount'),
	'materialsCount'=>$countColumn('materialsCount'),
	'licsCount'=>$countColumn('licsCount'),
	'deliveryStatus'=>[
		'contentOptions' => function($data) {
			switch ($data->deliveryState) {
				//case Contracts::DELIVERY_PAYMENT_WAIT:
				//	return ['class' => 'contracts-1attach-column'];
				
				case Contracts::DELIVERY_INCOMPLETE:
					return ['class' => 'contracts-1attach-column table-danger'];
				
				case Contracts::DELIVERY_COMPLETE:
					return ['class' => 'contracts-1attach-column table-success'];
				
				default:
					return ['class' => 'contracts-1attach-column'];
			}
			
		},
		'value'=>function($data){
			/** @var Contracts $data */
			switch ($data->deliveryState) {
				case Contracts::DELIVERY_PAYMENT_WAIT:
					return '<span qtip_ttip="Ожидаем оплату"><i class="fas fa-dollar-sign"></i></span>';

				case Contracts::DELIVERY_INCOMPLETE:
					return '<span qtip_ttip="Ожидаем поставку:<br>'.(implode('<br>',$data->undeliveredDescription)).'">'
							.'<i class="fas fa-truck"></i>'
						.'</span>';

				case Contracts::DELIVERY_COMPLETE:
					return '<i class="far fa-check-circle"></i>';

				default:
					return '';
			}
		},
		'filter'=>[true=>'С поставками',false=>'Без поставок'],
		//'filterType'=>GridView::FILTER_SELECT2
		'filterInputOptions'=>['style'=>'padding:0; background:#fff'],
	],
];
