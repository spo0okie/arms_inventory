<?php

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ArrayDataProvider */
/* @var $model Services */

use app\components\DynaGridWidget;
use app\components\ModelFieldWidget;
use app\components\ShowArchivedWidget;
use app\models\Comps;
use app\models\Services;
use app\models\Techs;
use kartik\editable\Editable;

//эта страничка вызывается из другой, где есть этот виджет,
//поэтому хак со сменой поведения архивных элементов по умолчанию делаем руками, а не автоматом
ShowArchivedWidget::$defaultValue=false;
$static_view=false;
$compColumns=include Yii::getAlias('@app').'/views/comps/columns.php';
$techsColumns=include Yii::getAlias('@app').'/views/techs/columns.php';

/** Для малых долей показываем десятые, начиная с десяти — целые единицы. */
$format=static fn($amount)=>Yii::$app->formatter->asDecimal(
	$amount,null,[NumberFormatter::MAX_FRACTION_DIGITS=>$amount<10?1:0]
);

/** В строке сравниваем долю сервиса с ресурсами ВМ, в итоге — с резервом сервиса. */
$resourceColumn=static function(callable $resource,$reserved) use ($model,$dataProvider,$format): array {
	$footer=static function(array $rows) use ($model,$resource,$reserved,$format): string {
		$used=0;
		foreach ($rows as $vm) {
			// В общей таблице также есть оборудование, физические и архивные ОС.
			if (!$vm instanceof Comps || $vm->ignore_hw!=1 || $vm->archived) continue;
			$used+=$vm->recursiveServicePartialWeight($model->id)*$resource($vm);
		}
		return $format($used).($reserved ? ' / '.$reserved : '');
	};
	return [
		'value'=>static function($vm) use ($model,$resource,$format): string {
			if (!$vm instanceof Comps || !$vm->ignore_hw) return '';
			$amount=$resource($vm);
			$partial=$format($vm->recursiveServicePartialWeight($model->id)*$amount);
			$total=$format($amount);
			return $total==$partial ? $total : "$partial / $total";
		},
		// DynaGrid пропускает обработчики пустой страницы. Резерв нужен и при отсутствии ВМ.
		'footer'=>$dataProvider->allModels ? $footer : $footer([]),
	];
};

$vmRes=[
	'vCpuCores'=>$resourceColumn(static fn(Comps $vm)=>$vm->getCpuCoresCount(),$model->vm_cores),
	'vRamGb'=>$resourceColumn(static fn(Comps $vm)=>$vm->getRamGb(),$model->vm_ram),
	'vHddGb'=>$resourceColumn(static fn(Comps $vm)=>$vm->getHddGb(),$model->vm_hdd),
	'name'=>[
		'value' => function ($data) use ($compColumns,$techsColumns) {
			if (get_class($data)== Comps::class) return $compColumns['name']['value']($data);
			if (get_class($data)== Techs::class) return $techsColumns['model']['value']($data);
			return 'Class error: '.get_class($data);
		},
		'contentOptions'=>function ($data) use ($compColumns) {
			if (get_class($data)== Comps::class) return $compColumns['name']['contentOptions']($data);
			return [];
		}
	],
	'ip'=>[
		'wrapMode'=>null,
		'value' => function ($data) use ($compColumns,$techsColumns) {
			if (get_class($data)== Comps::class) return $compColumns['ip']['value']($data);
			if (get_class($data)== Techs::class) return $techsColumns['ip']['value']($data);
			return 'Class error: '.get_class($data);
		}
	],
	// У ОС и оборудования теперь одинаковые правила вывода MAC и сервисов.
	'mac',
	'services_ids',
	'comment'=>[
		'class'=>'kartik\grid\EditableColumn',
		'editableOptions'=> function ($model) {
			$field='error';
			$class='error';
			if (get_class($model)== Comps::class) {$class='comps';$field='comment';}
			if (get_class($model)== Techs::class) {$class='techs';$field='history';}
		return [
			'name'=>'comment',
			'header'=>'Комментарий',
			'format'=>Editable::FORMAT_LINK,
			'inputType' => Editable::INPUT_TEXT,
			'inlineSettings' => [
				'templateBefore'=>'<div class="kv-editable-form-inline d-flex w-100 g-0 m-0"><div class="mb-2">{loading}</div>',
			],
			'asPopover' => false,
			'value' => $model[$field],
			'buttonsTemplate'=>'{submit}',
			'options' => [
				'class' => 'w-100',
				'placeholder'=>'Введите комментарий...',
			],
			'containerOptions'=>['class'=>'w-100 p-0 m-0'],
			'contentOptions'=>['class'=>'p-0 m-0'],
			'inputFieldConfig'=>['options'=>['class'=>'flex-grow-1']],
			'editableValueOptions'=>['class'=>'p-0 m-0 border-0 text-start bg-transparent',],
			'formOptions' => [
				'action' => [
					'/'.$class.'/editable',
				]
			],
		];},
	],
	//'comment',
	'os'=>array_merge($compColumns['os'],[
		'value' => function ($data) use ($compColumns,$techsColumns) {
			if (get_class($data)== Comps::class) return $compColumns['os']['value']($data);
			return '';
		}
	]),
	'arm_id'=>[
		'label'=>'Инв. номер',
		'value' => function ($data) use ($compColumns,$techsColumns) {
			if (get_class($data)== Comps::class) return $compColumns['arm_id']['value']($data);
			if (get_class($data)== Techs::class) return $techsColumns['num']['value']($data);
			return '';
		}
	],
	'places_id'=>[
		'value' => function ($data) use ($compColumns,$techsColumns) {
			if (get_class($data)== Comps::class) return $compColumns['places_id']['value']($data);
			if (get_class($data)== Techs::class) return $techsColumns['place']['value']($data);
			return 'Class error: '.get_class($data);
		}
	],
	'maintenanceJobs' => [
		'value' => function ($data) {return ModelFieldWidget::widget(['model'=>$data,'field'=>'maintenanceJobs','title'=>false,'item_options'=>['static_view'=>true]]);},
	],
	'effectiveMaintenanceReqs'=>[
		'value' => function ($data) use ($compColumns,$techsColumns) {
			if (get_class($data)== Comps::class) return $compColumns['effectiveMaintenanceReqs']['value']($data);
			if (get_class($data)== Techs::class) return $techsColumns['effectiveMaintenanceReqs']['value']($data);
			return 'Class error: '.get_class($data);
		}
	],
	'lics'=>[
		'value' => function ($data) use ($compColumns,$techsColumns) {
			if (get_class($data)== Comps::class) return $compColumns['lics']['value']($data);
			if (get_class($data)== Techs::class) return $techsColumns['lics']['value']($data);
			return 'Class error: '.get_class($data);
		}
	],

];

?>
<div class="comps-index">
	<?= DynaGridWidget::widget([
		'id' => 'services-comps-index',
		'pageUrl'=>['/services/view','id'=>$model->id],
		'model' => new Comps(),
		'panel' => false,
		'columns' => array_merge(
			//include Yii::getAlias('@app').'/views/comps/columns.php',
			$vmRes
		),
		'defaultOrder' => ['name','ip','mac','services_ids','comment','os','vCpuCores','vRamGb','vHddGb','arm_id','places_id','raw_version'],
		'dataProvider' => $dataProvider,
		'toggleButtonGrid'=>[
			'label' => '<i class="fas fa-wrench fa-fw"></i>',
			'title' => 'Персонализировать настройки таблицы',
			'data-pjax' => false,
			'class' => 'd-none',
		],
		'gridOptions' => [
			'layout'=>'{dynagrid}{items}<div class="servicesCompsIndexExport">{export}</div>',
			'showFooter' => true,
			'pjax' => true,
			'pjaxSettings' => ['options'=>[
				'enablePushState'=>false,
				'enableReplaceState'=>false,
			]],
			'rowOptions'=>function($data){return[
				'class'=> ShowArchivedWidget::archivedClass($data),
				'style'=> ShowArchivedWidget::archivedDisplay($data),
			];}
		],
	]) ?>
</div>
