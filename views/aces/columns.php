<?php

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

use app\components\widgets\page\ModelWidget;
use app\models\Aces;
use app\models\Acls;

$renderer=$this;
$glue='<br/>';
return [
	//['class' => 'yii\grid\SerialColumn'],
	
	'subject_nodes'=>[
		'preparePage'=>[Aces::class,'loadGridSubjectNodes'],
		'contentOptions'=>function($data) use ($glue){ return [
			'field'=>'nodes',
			'lineBr'=>false,
			'card_options'=>['cardClass' => 'p-1 text-nowrap',],
			'item_options'=>[
				'show_ips'=>$data->hasIpAccess(),
				'show_phone'=>$data->hasPhoneAccess(),
				'short'=>true,
			],
			'glue'=>$glue
		];}
	],
	'subjects'=>[
		'preparePage'=>static fn($rows)=>Aces::loadGridSubjects($rows,true),
		'contentOptions'=>function($data) use ($glue){ return [
			'card_options'=>['cardClass' => 'p-1 text-nowrap',],
			'lineBr'=>false,
			'item_options'=>[
				'show_ips'=>$data->hasIpAccess(),
				'show_phone'=>$data->hasPhoneAccess(),
				'short'=>true,
			],
			'glue'=>$glue
		];}
	],
	'access_types'=>[
		'value'=>function($data) use ($renderer,$glue){
			$items=[];
			foreach ($data->accessTypes as $type) {
				$params=$data->getIpParams()[$type->id]??null;
				$items[]=$type->renderItem($renderer,[
					'static_view'=>true,
					'suffix'=>$params?': '.$params:'',
				]);
			}
			return implode($glue,$items);
		},
	],
	'name'=>[
		'preparePage'=>[Aces::class,'loadGridNames'],
		'contentOptions'=>['static_view'=>false,'modal'=>true]
	],
	'schedule'=>[
		'preparePage'=>static fn($rows)=>Acls::loadRelatedModels($rows,'acl.schedule.acls'),
		'value'=>function($data) use ($renderer){
			if (is_object($data->acl) && is_object($data->acl->schedule))
				return $data->acl->schedule->renderItem($renderer,['static_view'=>false,'modal'=>true]);
			return '<i>отсутствует</i>';
		}
	],
	'resource'=>[
		'preparePage'=>static fn($rows)=>Acls::loadGridResources(Aces::loadRelatedModels($rows,'acl')),
		'value'=>function($data) use ($renderer,$glue){
			if (is_object($data->acl))
				return ModelWidget::widget(['model'=>$data->acl,'options'=>['static_view'=>false,'modal'=>true]]);
			return '';
		}
	],
	//маршрут: полные цепочки, в которых участвует запись; без соседних хопов — она сама
	//одним хопом (Aces::routesOrSelf)
	'transit'=>[
		'preparePage'=>[Aces::class,'loadGridRoutes'],
		'value'=>function($data) use ($renderer,$glue){
			return $renderer->render('/aces/routes',[
				'routes'=>$data->accessRoutes,
				'current'=>$data->id,
				'glue'=>$glue,
			]);
		},
	],
	'resource_nodes'=>[
		'preparePage'=>static fn($rows)=>Acls::loadGridResourceNodes(Aces::loadRelatedModels($rows,'acl')),
		'contentOptions'=>function($data) use ($glue){ return [
			'model'=>$data->acl,
			'field'=>'nodes',
			'lineBr'=>false,
			'item_options'=>[
				'show_ips'=>is_object($data->acl)?$data->acl->hasIpAccess():false,
				'ips_prefix'=>':',
				'ips_glue'=>',',
				'ips_options'=>['static_view'=>true]
			],
			'glue'=>$glue,
		];}
	],

	//['class' => 'yii\grid\ActionColumn'],
];

