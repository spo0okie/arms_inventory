<?php

/* @var $this yii\web\View */
/* @var $searchModel yii\base\Model|null Поиск может относиться к другой таблице карточки. */

use app\components\ExpandableCardWidget;
use app\components\ListObjectsWidget;
use app\components\ModelFieldWidget;
use app\components\widgets\page\ModelWidget;
use app\models\TechModels;
use app\models\Techs;
use app\models\TechsSearch;
use app\models\TechStates;
use app\models\TechTypes;
use kartik\grid\GridView;
use yii\helpers\Html;
use yii\web\JsExpression;


if(!isset($static_view)) $static_view=false;

$renderer = $this;

// При ошибке валидации TechsSearch не применяет фильтры, и тип оборудования не задан.
$commentType = null;
if (($searchModel ?? null) instanceof TechsSearch && !$searchModel->hasErrors()) {
	// Прямой фильтр по типу имеет приоритет над типом выбранной модели.
	if ($searchModel->type_id) {
		$commentType = TechTypes::findLoaded($searchModel->type_id);
	} elseif ($searchModel->model_id) {
		$commentType = TechModels::findLoaded($searchModel->model_id)?->type;
	}
}


$columns=[
	'attach'=>[
		'value' => function ($data) use ($renderer) {
			return $renderer->render('/techs/map/item-attachments', ['model' => $data]);
		}
	],

	'num'=> [
		'value' => function ($data) use ($static_view) {
			return ModelWidget::widget(['model'=>$data,'options'=>['static_view'=>$static_view]]);
		}
	],

	'sn',
	'inv_num',
	'uid',
	'inv_sn'=>[
		'value' => function ($data) use ($renderer) {
			$tokens=[];

			if (strlen($data->sn??'')) $tokens[]=$data->sn;
			if (strlen($data->inv_num??'')) $tokens[]=$data->inv_num;
			if (strlen($data->uid??'')) $tokens[]=$data->uid;
			return Html::encode(implode(', ',$tokens));

		},
		'contentOptions'=>function ($data) {
			/* @var $data Techs */
			return [
				'class'=>'inv_num_col',
				'qtip_ttip'=>
					'<strong>'.$data->getAttributeIndexLabel('sn').':</strong> '.($data->sn?$data->sn:'<i>отсутствует</i>').
					'<br />'.
					'<strong>'.$data->getAttributeIndexLabel('inv_num').':</strong> '.($data->inv_num?$data->inv_num:'<i>отсутствует</i>').
					($data->uid?('<br /><strong>'.$data->getAttributeIndexLabel('uid').':</strong> '.$data->uid):'')
			];
		},

	],

	'user' => [
		'value' => function ($data) use ($renderer) {
			return is_object($data->user)?ModelWidget::widget(['model'=>$data->user,'options'=>['short'=>true]]):null;
		}
	],

	'user_position' => [
		'value' => function ($data) use ($renderer) {
			return is_object($data->user) ?"<span class='arm_user_position'>{$data->user->Doljnost}</span>": null;
		},
	],

	'user_dep' => [
		'value' => function ($data) use ($renderer) {
			return (is_object($data->user) && is_object($data->user->orgStruct)) ?
				ModelWidget::widget(['model'=>$data->user->orgStruct]):null;
		},
	],
	'departments_id' => [
		'value' => function ($data) {
			return (is_object($data->department)) ? $data->department->name:null;
		},
	],

	'partners_id' => [
		'value' => function ($data) use ($renderer) {
			return (is_object($data->partner)) ? ModelWidget::widget(['model'=>$data->partner,'options'=>['static_view'=>true]]) :null;
		},
	],

	'comp_id' => [
		'value' => function ($data) use ($renderer) {
			return is_object($data->comp) ? ModelWidget::widget(['model'=>$data->comp]) : null;
		},
		'contentOptions'=>function ($data) {return [
			'class'=>'arm_hostname '.$data->updatedRenderClass
		];}
	],

	'comp_hw' => [
		'value' => function ($data) use ($renderer) {
			return $renderer->render('/hwlist/shortlist',['model'=>$data->hwList,'arm_id'=>$data->id]);
		},
	],

	'comp_updated_at' => [
		'value' => 'comp.updated_at',
	],

	'ip' => [
		'value' => function ($data) use ($renderer) {
			if (is_object($data)) {
				$output=[];

				if (is_object($data->comp)) {
					foreach ($data->comp->netIps as $ip)
						$output[$ip->addr]=$ip;
				}

				foreach ($data->netIps as $ip)
					$output[$ip->addr]=$ip;

				return ExpandableCardWidget::widget(['content'=>ListObjectsWidget::inline($output,['static_view'=>true],'<br />')]);
			}
			return null;
		},
	],
	'mac' => [
		'value'=>function ($data) {return Html::tag('span', Techs::formatMacs($data->mac,'<br />'),[
			'class'=>'mac_address'
		]);},
	],

	'model' => [
		'value' => function ($data) use ($renderer) {
			return is_object($data->model) ? ModelWidget::widget(['model'=>$data->model,'options'=>['long' => true]]) : null;
		}
	],
	'place' => [
		'value' => function ($data) use ($renderer) {
			return ModelWidget::widget(['model'=>$data->place,'options'=>['full' => true]]);
		}
	],
	'services_ids' => [
		'value' => function ($data) use ($renderer) {
			return ListObjectsWidget::widget([
				'models'=>$data->services,
				'title'=>false,
				'item_options'=>['static_view'=>true],
				'card_options'=>['cardClass'=>'mb-0']
			]);
		},
	],

	'state_id' => [
		'value' => function ($data) use ($renderer) {
			return ModelWidget::widget(['model'=>$data->state]);
		},
		'filterType'=>GridView::FILTER_SELECT2,
		'filter'=> TechStates::fetchNames(),
		'filterWidgetOptions' => [
			'hideSearch'=>true,
			'showToggleAll'=>false,
			'pluginOptions' => [
				'allowClear' => true,
				'placeholder' => '',
				//'debug' => true,
				'multiple'=>true,
				'closeOnSelect' =>false,
				'selectionAdapter' => new JsExpression('$.fn.select2.amd.require("CountChoicesSelectionAdapter")'),
			],
		],
	],
	'comment'=> [
		// DynaGrid выводит label как HTML. Для пустой подписи он берёт название из модели.
		'label'=> Html::encode($commentType->comment_name ?? ''),
		'format' => 'ntext',
	],
	//записная книжка оборудования (issue #206) — доступна как колонка и для поиска
	'history'=> [
		'format' => 'ntext',
		'value' => function ($data) {
			return \yii\helpers\StringHelper::truncate((string)$data->history, 200);
		},
	],
	'effectiveMaintenanceReqs' => [
		'value' => function ($data) {
			/** @var $data Techs */
			return ModelFieldWidget::widget([
				'model'=>$data,
				'field'=>'effectiveMaintenanceReqs',
				'title'=>false,
				'item_options'=>[
					'static_view'=>true,
					'jobs'=>$data->maintenanceJobs
				],
			]);
		},
	],
	'maintenanceJobs' => [
		'value' => function ($data) {return ModelFieldWidget::widget(['model'=>$data,'field'=>'maintenanceJobs','title'=>false,'item_options'=>['static_view'=>true]]);},
	],
	'lics' => [
		'value'=>function ($data) use ($renderer) {
			/** @var Techs $data */
			$items=[];
			foreach ($data->licItems as $item) $items[]=ModelWidget::widget(['model'=>$item]);
			foreach ($data->licGroups as $item) $items[]=ModelWidget::widget(['model'=>$item]);
			foreach ($data->licKeys as $item) $items[]=ModelWidget::widget(['model'=>$item]);
			return count($items)?ExpandableCardWidget::widget(['content'=>implode('<br>',$items),'cardClass'=>'line-br']):'';
		},
	],
	'itStaff' =>[
		'contentOptions' => ['item_options'=>['short'=>true]],
	]

];

if (Yii::$app->params['techs.hostname.enable']??false) {
	$columns[] = 'hostname';
}

return $columns;
