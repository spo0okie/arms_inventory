<?php

use app\components\DynaGridWidget;
use app\components\HistoryWidget;
use app\components\ModelFieldWidget;
use app\components\TabsWidget;
use app\models\LicGroups;
use app\models\SoftTagDecision;
use yii\helpers\Html;
use yii\widgets\DetailView;

/* @var $this yii\web\View */
/* @var $model app\models\Soft */
/* @var $searchModel app\models\SoftSearch */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $licProvider yii\data\ActiveDataProvider */
/* @var $versionRules app\models\SoftVersionTagRule[] */

$this->title = (is_object($model->manufacturer)?$model->manufacturer->name.' ':'').$model->descr;
//крошки собираются автоматически в layout (views/layouts/main.php)

$keysCount=0;

foreach ($licProvider->models as $lic) {
	$keysCount+=$lic->activeCount;
}

$nonAgreedClass=($model->isFree||$model->isIgnored)?'':'table-warning';
$scans='';
foreach ($model->scans??[] as $scan) $scans.= $this->render('/scans/thumb',[
	'model'=>$scan,
	'soft_id'=>$model->id,
	'static_view'=>true
]);

$this->params['headerContent']=$this->render('header',['model'=>$model]);

$badge='<span class="badge rounded-pill p-1 m-1 bg-warning">';

$tabs=[];
// Статусы выводятся по сохранённым назначениям текущей страницы.
$searchModel->loadVersionTags(array_column($dataProvider->models,'id'));
// Решения подгружаем только для тегов с включённым набором статусов.
$statusTags = [];
foreach ($versionRules as $rule) {
	if ($rule->tag?->status_set) $statusTags[$rule->tag_id] = $rule->tag_id;
}
$decisions = $statusTags ? SoftTagDecision::forInstallations(['soft_id'=>$model->id, 'tag_id'=>$statusTags]) : [];
$tabs[]=[
	'id'=>'hits',
	// Учитываем все ОС по текущим фильтрам, включая следующие страницы таблицы.
	'label'=>'Обнаружения '.TabsWidget::badgeStart.$dataProvider->totalCount.TabsWidget::badgeEnd,
	'content'=> (
			count($model->compRescans)?
				(\app\components\StripedAlertWidget::widget(['title'=>'Данные устарели, ожидается фоновое сканирование '.count($model->compRescans).' компьютеров']))
			:'')
		.DynaGridWidget::widget([
		'header'=>'Установки',
		'id' => 'soft-comps-list',
		'columns' => array_merge(include Yii::getAlias('@app').'/views/comps/columns.php', [
			'versionTags'=>[
				'label'=>'Теги установки','format'=>'raw','filter'=>false,
				'contentOptions'=>['class'=>'text-wrap text-break'],
				'headerOptions'=>['style'=>'width:21%'],
				'value'=>function ($comp) use ($searchModel, $decisions, $model) {
					$tags = $searchModel->versionTags($comp->id, $versions);
					$lines = [];
					foreach ($tags as $tag) {
						$line = $tag->renderItem($this);
						if ($tag->status_set) {
							foreach ($versions[$tag->id] as $version) {
								$line .= '<br>'.Html::encode($version).' '.$this->render('/tags/_decision', [
									'tagId'=>$tag->id, 'compId'=>$comp->id, 'softId'=>$model->id,
									'version'=>$version, 'from'=>'soft',
									'decision'=>$decisions[$tag->id][$comp->id][$model->id][$version] ?? null,
								]);
							}
						}
						$lines[] = $line;
					}
					return implode(' ', $lines);
				},
			],
			'installedVersion'=>[
				'label'=>'Версия пакета',
				'filterInputOptions'=>['class'=>'form-control','placeholder'=>'Точная версия'],
				'value'=>static fn($comp)=>$searchModel->versionLabel($comp->id),
			],
			'softAgreed'=>[
				'header'=>'В паспорте',
				//id-шники через loaderIds (один запрос на все строки): чтение `soft_ids`
				//(LinkerBehavior) грузило бы список ПО каждой ОС отдельными запросами;
				//in_array вместо array_search - позиция 0 давала бы ложное "нет"
				'value'=>function($comp) use ($model) {
					/** @var \app\models\Comps $comp */
					return in_array($model->id,$comp->loaderIds('soft') ?? $comp->soft_ids)?'да':'нет';
				},
				'contentOptions'=>function($comp) use ($model,$nonAgreedClass) {
					/** @var \app\models\Comps $comp */
					return ['class'=>in_array($model->id,$comp->loaderIds('soft') ?? $comp->soft_ids)?'table-success':$nonAgreedClass];
				},
			]
		]),
		'defaultOrder' => ['name','installedVersion','versionTags','ip','mac','os','updated_at','arm_id','places_id','raw_version','softAgreed'],
		'dataProvider' => $dataProvider,
		'filterModel' => $searchModel,
		//'panel'=>true
	]),
	'headerOptions'=>['class'=>!$dataProvider->totalCount?'muted-tab':'']
];

$tabs[]=[
	'id'=>'version-rules',
	'label'=>'Правила тегирования '.TabsWidget::badgeStart.count($versionRules).TabsWidget::badgeEnd,
	'content'=>$this->render('_version_rules', compact('versionRules','model')),
	'headerOptions'=>['class'=>!$versionRules?'muted-tab':''],
];

$tabs[]=[
	'id'=>'licGroups',
	'label'=>'Совместимые лицензии '.TabsWidget::badgeStart.count($model->licGroups).TabsWidget::badgeEnd,
	'content'=>DynaGridWidget::widget([
		'id' => 'soft-lic-groups-list',
		'header'=>'Типы лицензий',
		'columns' => include Yii::getAlias('@app').'/views/lic-groups/columns.php',
		//'defaultOrder' => ['name','ip','mac','os','updated_at','arm_id','places_id','raw_version'],
		'dataProvider' => $licProvider,
		'createButton'=>count($licProvider->models)?('Активных лицензий: '.$keysCount):'',
		'model'=>new LicGroups(),
	]),
	'headerOptions'=>['class'=>!count($model->licGroups)?'muted-tab':''],
];

TabsWidget::addWikiLinks($tabs,$model->links);	//добавляем из вики

$this->params['navTabs']=$tabs;
$this->params['tabsParams']=[
	'cookieName'=>'soft-view-tab-'.$model->id,
];
