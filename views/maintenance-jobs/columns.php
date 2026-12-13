<?php

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

use app\components\ListObjectsWidget;
use app\components\gridColumns\ExpandableCardColumn;
use app\components\TableTreePrefixWidget;
use app\models\MaintenanceJobs;
use app\modules\schedules\models\Schedules;

if(!isset($static_view))$static_view=false;
$renderer = $this;

// Связи расписания и объектов готовим только после применения раскладки.
return MaintenanceJobs::withGridRelations([
	'name'=>TableTreePrefixWidget::nameColumn(
		fn($job)=>$job->renderItem($this,['noDelete'=>true])
	)+['options'=>['modal'=>true]],
	'descriptionRecursive',
	'schedule'=>[
		'preparePage'=>static function(array $rows): void {
			$jobs=MaintenanceJobs::loadGridParents($rows,'schedule');
			Schedules::loadGridDescriptions(MaintenanceJobs::loadRelatedModels($jobs,'schedule'));
		},
		'value'=>function($data) use ($renderer){
			/** @var Schedules $schedule */
			if (is_object($schedule=$data->scheduleRecursive)) {
				$descr=$schedule->description?
					$schedule->description:
					$schedule->workTimeDescription;
				return $schedule->renderItem($this,['name'=>$descr]);
			} return null;
		},
	],
	'objects'=>[
		'class'=>ExpandableCardColumn::class,
		'value'=>function($data) use ($renderer){
			$output=[];
			foreach ($data->comps as $comp) {
				$output[$comp->sname]=$comp;
			}
			foreach ($data->techs as $tech) {
				$output[$tech->sname]=$tech;
			}
			foreach ($data->services as $service) {
				$output[$service->name]=$service;
			}
			ksort($output);
			return ListObjectsWidget::inline($output,['static_view'=>false],'<br />');
		},
	],
]);
