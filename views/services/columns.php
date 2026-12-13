<?php

use app\components\ListObjectsWidget;
use app\components\ModelFieldWidget;
use app\components\TableTreePrefixWidget;
use app\components\TextFieldWidget;
use app\components\UrlListWidget;
use app\models\Services;

use app\components\widgets\page\ModelWidget;
use yii\helpers\Html;

/** Короткий список показываем сразу, длинный раскрываем в собственной ячейке. */
$renderTotal=static function(array $items,string $unit): string {
	if (!$items) return '';
	$content=ListObjectsWidget::inline($items,['short'=>true]);
	if (count($items)>10) {
		$content=Html::tag('details',Html::tag('summary','Показать '.count($items).' '.$unit).$content);
	}
	return 'На странице<br>'.$content;
};

return Services::withGridRelations([
	// Родитель уже показан выше только для вложенных строк дерева.
	'name'=>TableTreePrefixWidget::nameColumn(
		static fn(Services $service)=>ModelWidget::widget(['model'=>$service,'options'=>[
			'noDelete'=>true,'icon'=>true,'crop_parent'=>(bool)$service->treeDepth,
		]]),
		connectChildren:true
	)+['preparePage'=>[Services::class,'loadGridParents']],
	'segment' => [
		'value' => function ($data) {return ModelWidget::widget(['model'=>$data->segmentRecursive]);},
	],
	'description' => [
		'preparePage'=>[Services::class,'loadGridParents'],
		'value' => function ($data) {
			$descr=TextFieldWidget::widget(['model'=>$data,'field'=>'descriptionRecursive','outerClass'=>'mb-0']);
			$urls=UrlListWidget::Widget(['list'=>$data->links]);
			if ($descr && $urls && !\app\helpers\StringHelper::endsWith($descr,'</div>',false))
				$descr.='<br>';
			return $descr.$urls;
		},
	],
	'responsible' => [
		//'header' => 'Отв., поддержка.',
		'value' => function ($data) {
			/** @var Services $data  */

			$output = [];
			if (is_object($data->responsibleRecursive))
				$output[] = '<div class="pe-2"><strong>'.ModelWidget::widget(['model'=>$data->responsibleRecursive,'options'=>['short'=>true]]).'</strong></div>';
			
			if (is_object($data->infrastructureResponsibleRecursive))
				$output[] = '<div class="pe-2"><strong>'.ModelWidget::widget(['model'=>$data->infrastructureResponsibleRecursive,'options'=>['short'=>true]]).'</strong></div>';
			
			if (is_array($data->supportRecursive)) foreach ($data->supportRecursive as $user)
				$output[] = '<div class="pe-2">'.ModelWidget::widget(['model'=>$user,'options'=>['short'=>true]]).'</div>';
			
			if (is_array($data->infrastructureSupportRecursive)) foreach ($data->infrastructureSupportRecursive as $user)
				$output[] = '<div class="pe-2">'.ModelWidget::widget(['model'=>$user,'options'=>['short'=>true]]).'</div>';
			
			return '<div class="d-flex flex-wrap">'. implode(' ', $output).'</div>';
		},
		// В итог входят ответственные за сервис и его поддержка, без отдельной группы инфраструктуры.
		'footer'=>static function(array $rows) use ($renderTotal): string {
			$users=[];
			foreach ($rows as $service) {
				if ($user=$service->responsibleRecursive) $users[$user->id]??=$user;
				foreach ($service->supportRecursive??[] as $user) $users[$user->id]??=$user;
			}
			return $renderTotal($users,'человек');
		},
	],
	'arms' => [
		'preparePage'=>[Services::class,'loadGridArms'],
		'value' => function ($data) {
			$output = [];
			if (is_array($data->arms)) foreach ($data->arms as $arm)
				$output[] = '<div class="pe-2">'.ModelWidget::widget(['model'=>$arm,'options'=>['static_view'=>true]]).'</div>';
			return '<div class="d-flex flex-wrap">'. implode(' ', $output).'</div>';
		},
	],
	'comps' =>[
		'value' => function ($data) {
			$output = [];
			if (is_array($data->comps)) foreach ($data->comps as $comp)
				$output[] = '<div class="pe-2">'.ModelWidget::widget(['model'=>$comp,'options'=>['static_view'=>true]]).'</div>';
			return '<div class="d-flex flex-wrap">'. implode(' ', $output).'</div>';
		},
	],
	'techs'=>[
		'value' => function ($data) {
			$output = [];
			if (is_array($data->techs)) foreach ($data->techs as $tech)
				$output[] = '<div class="pe-2">'.ModelWidget::widget(['model'=>$tech,'options'=>['static_view'=>true]]).'</div>';
			return '<div class="d-flex flex-wrap">'. implode(' ', $output).'</div>';
		},
	],
	'compsAndTechs'=> [
		'value' => function ($data) {
			$output = [];
			if (is_array($data->comps)) foreach ($data->comps as $comp)
				$output[] = '<div class="pe-2">'.ModelWidget::widget(['model'=>$comp,'options'=>['static_view'=>true]]).'</div>';
			if (is_array($data->techs)) foreach ($data->techs as $tech)
				$output[] = '<div class="pe-2">'.ModelWidget::widget(['model'=>$tech,'options'=>['static_view'=>true]]).'</div>';
			return '<div class="d-flex flex-wrap">'.implode(' ', $output).'</div>';
		},
		// Одинаковые ID у ОС и оборудования обозначают разные объекты.
		'footer'=>static function(array $rows) use ($renderTotal): string {
			$comps=$techs=[];
			foreach ($rows as $service) {
				foreach ($service->comps as $comp) $comps[$comp->id]??=$comp;
				foreach ($service->techs as $tech) $techs[$tech->id]??=$tech;
			}
			return $renderTotal(array_merge($comps,$techs),'элементов');
		},
		//'contentOptions'=>['class'=>'d-flex flex-row']
	],
	'sites'=> [
		'preparePage'=>[Services::class,'loadGridSites'],
		'value' => function ($data) {
			$output = [];
			if (is_array($data->sitesRecursive)) foreach ($data->sitesRecursive as $site)
				$output[] = '<div class="pe-2">'.ModelWidget::widget(['model'=>$site,'options'=>['short'=>true]]).'</div>';
			return '<div class="d-flex flex-wrap">'.implode(' ', $output).'</div>';
		},
	],
	'providingSchedule' => [
		'value' => function ($data) {return $data->providingScheduleRecursive?$data->providingScheduleRecursive->renderItem($this,['static_view'=>true,'empty'=>'']):null;},
	],
	'supportSchedule' => [
		'value' => function ($data) {return $data->supportScheduleRecursive?$data->supportScheduleRecursive->renderItem($this,['static_view'=>true,'empty'=>'']):null;},
	],
	'maintenanceReqs' => [
		'value' => function ($data) {
			/** @var $data Services */
			return ModelFieldWidget::widget([
				'model'=>$data,
				'field'=>'maintenanceReqsRecursive',
				'title'=>false,
				'card_options'=>['cardClass'=>'m-0']
			]);
		},
	],
	'maintenanceJobs' => [
		'value' => function ($data) {return ModelFieldWidget::widget(['model'=>$data,'field'=>'maintenanceJobs','title'=>false,'item_options'=>['static_view'=>true]]);},
	],
	'weight',
	'tags',
	'updated_at'
]);


