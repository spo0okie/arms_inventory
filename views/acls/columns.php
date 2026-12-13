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

	//колонки-агрегаты (субъекты доступа) собираются из ACE этого ACL - models=>$data->aces;
	//остальные колонки - вычисляемые атрибуты самого ACL (ресурс, его узлы, типы доступа)
	'subjects_nodes'=>[
		'preparePage'=>static fn($rows)=>Aces::loadGridSubjectNodes(Acls::loadRelatedModels($rows,'aces')),
		'contentOptions'=>function($data) use ($glue){ return [
			'models'=>$data->aces,
			'field'=>'nodes',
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
	'subjects'=>[
		'preparePage'=>static fn($rows)=>Aces::loadGridSubjects(Acls::loadRelatedModels($rows,'aces'),true),
		'contentOptions'=>function($data) use ($glue){ return [
			'models'=>$data->aces,
			'field'=>'subjects',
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
		'contentOptions'=>function($data) use ($glue){ return [
			'field'=>'accessTypes',
			'card_options'=>['cardClass' => 'p-1 text-nowrap',],
			'lineBr'=>false,
			'item_options'=>[
				'show_ips'=>$data->hasIpAccess(),
			],
			'glue'=>$glue
		];}
	],
	'schedule'=>[
		'preparePage'=>static fn($rows)=>Acls::loadRelatedModels($rows,'schedule.acls'),
		'value'=>function($data) use ($renderer){
			if (is_object($data->schedule))
				return $data->schedule->renderItem($renderer,['static_view'=>false,'modal'=>true]);
			return '<i>отсутствует</i>';
		}
	],
	'resource'=>[
		'preparePage'=>[Acls::class,'loadGridResources'],
		//ссылка ведет на сам ACL (его имя - имя ресурса), как и в списке ACE
		'value'=>function($data) use ($renderer){
			if (is_object($data))
				return ModelWidget::widget(['model'=>$data,'options'=>['static_view'=>false,'modal'=>true]]);
			return '';
		}
	],
	//маршрут: цепочки, проходящие через записи этого списка доступа; запись без соседних
	//хопов — сама одним хопом (Aces::routesOrSelf)
	'transit'=>[
		'preparePage'=>[Acls::class,'loadGridRoutes'],
		'value'=>function($data) use ($renderer,$glue){
			if (!count($data->aces)) return '';
			$routes=[];
			foreach ($data->aces as $ace) array_push($routes,...$ace->accessRoutes);
			return $renderer->render('/aces/routes',[
				'routes'=>$routes,
				'current'=>\yii\helpers\ArrayHelper::getColumn($data->aces,'id'),
				'glue'=>$glue,
			]);
		},
	],
	'resource_nodes'=>[
		'preparePage'=>[Acls::class,'loadGridResourceNodes'],
		'contentOptions'=>function($data) use ($glue){ return [
			'field'=>'nodes',
			'lineBr'=>false,
			'item_options'=>[
				'show_ips'=>$data->hasIpAccess(),
				'ips_prefix'=>':',
				'ips_glue'=>',',
				'ips_options'=>['static_view'=>true]
			],
			'glue'=>$glue,
		];}
	],

	//['class' => 'yii\grid\ActionColumn'],
];
