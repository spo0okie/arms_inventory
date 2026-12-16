<?php

/** Колонки ОС для основного списка и вложенных таблиц. */
/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

use app\components\ListObjectsWidget;
use app\components\widgets\page\ModelWidget;
use app\helpers\QueryHelper;
use app\models\Comps;
use app\models\CompsSearch;
use app\models\LoginJournal;
use app\models\Techs;
use yii\helpers\Html;

if(!isset($static_view))$static_view=false;
$renderer = $this;

//фильтр "ОС / софт" ищет по os|raw_soft|raw_hw (CompsSearch); если он заполнен,
//готовим PHP-зеркало этого поиска, чтобы показать в ячейке именно найденные строки отпечатков.
//В контекстах без фильтра (карточки soft/lic-*/maintenance-*) ячейка рендерится по классике
$osFilter=($searchModel??null) instanceof CompsSearch ? trim((string)($searchModel->os??'')) : '';
$osMatcher=strlen($osFilter) && QueryHelper::hasPositiveTokens($osFilter)
	? QueryHelper::stringMatcher($osFilter)
	: null;
// Состояние АРМ, обслуживание и лицензии используют определения оборудования.
$techColumns=include __DIR__.'/../techs/columns.php';
return [
	'name' => [
		'value' => function ($data) use ($renderer,$static_view) {
			return ModelWidget::widget(['model'=>$data,'options'=>['icon'=>true,'static_view'=>$static_view]]);
		},
		'contentOptions'=>function ($data) {return [
			'class'=>'arm_hostname '.$data->updatedRenderClass
		];}

	],
	'arm_id' => [
		'value' => function ($data) use ($renderer) {
			if (is_object($data->arm)) return ModelWidget::widget(['model'=>$data->arm,'options'=>['static_view'=>true]]);
			if (is_object($data->platform)) return ModelWidget::widget(['model'=>$data->platform,'options'=>['static_view'=>true]]);
			return '';
		},
	],
	'arm_state' => array_merge($techColumns['state_id'],[
		'value' => function ($data) use ($renderer) {
			return $data?->arm?->state?->renderItem($renderer);
		},
	]),
	'ip' => [
		'wrapMode'=>null,
		'value'=>static function (Comps $data) {
			// Имя ОС уже видно в строке, поэтому исключаем его из подписи IP.
			return ListObjectsWidget::grid($data->netIps,static function($ip) use ($data) {
				$name=strtolower($ip->name??'');
				$sname=$ip->text_addr.(trim($name) && $name!=strtolower($data->name) && $name!=strtolower($data->fqdn)?' ('.$ip->name.')':'');
				return ['static_view'=>true,'name'=>$sname];
			});
		},
	],
	'user_id' => [
		'value' => function ($data) use ($renderer) {
			return is_object($data->arm) && is_object($data->arm->user)?
				ModelWidget::widget(['model'=>$data->arm->user]) : null;
		},
	],
	// Ответственного определяет модель ОС, колонка включается в настройках таблицы.
	'responsible' => [
		'visible' => false,
		'filterAttribute' => 'responsibleName',
	],
	'user_position' => [
		'label' => 'Должность',
		'value' => function ($data) use ($renderer) {
			return is_object($data->arm) && is_object($data->arm->user)?
				"<span class='arm_user_position'>{$data->arm->user->Doljnost}</span>"
				: null;
		},
	],
	'places_id' => [
		'model' => new Techs(),
		'value' => function ($data) use ($renderer) {
			return (is_object($data->arm)&&is_object($data->arm->place)) ?
				ModelWidget::widget(['model'=>$data->arm->place,'options'=>['full' => 1]])
				: null;
		},
	],
	'services_ids',
	'tags' => [
		'filterAttribute'=>'tagName',
		'preparePage'=>[Comps::class, 'loadSoftwareTags'],
		'format'=>'raw',
		// В списке ОС к наследуемым тегам добавляются теги установок ПО.
		'wrapMode'=>null,
		'value'=>static fn(Comps $comp)=>ListObjectsWidget::grid($comp->displayTags),
	],
	'segments' => [
		'filterAttribute' => 'segmentName',
		'preparePage' => [Comps::class, 'loadSegments'],
		'contentOptions'=>['item_options'=>['static_view'=>false]],
	],
	'raw_hw' => [
		'value' => function ($data) {
			if (is_object($data)) {
				/** @var Comps $data */
				return $this->render('/hwlist/shortlist',['model'=>$data->hwList,'comp_id'=>$data->id,'vm'=>$data->ignore_hw]);
			}
			return null;
		},
	],
	'raw_soft' => [
		'wrapMode'=>null,
		'value'=>static fn(Comps $comp) => ListObjectsWidget::grid($comp->rawSoftLines),
	],
	'os' => [
		'label' => 'ОС / софт',
		// Только при поиске колонка может содержать несколько найденных строк.
		'wrapMode'=>$osMatcher ? 'list' : null,
		'value' => static function (Comps $data) use ($osMatcher) {
			if ($osMatcher && ($found=array_unique(array_filter($data->rawSearchLines,$osMatcher)))) {
				return ListObjectsWidget::grid($found);
			}
			return Html::encode($data->os);
		},
	],
	'mac',
	'raw_version',
	'updated_at',
	'comment',
	'effectiveMaintenanceReqs'=>$techColumns['effectiveMaintenanceReqs'],
	'maintenanceJobs'=>$techColumns['maintenanceJobs'],
	'lics'=>$techColumns['lics'],
	'ignore_hw'=>[
		'class' => '\kartik\grid\BooleanColumn',
		'trueLabel' => 'Y',
		'falseLabel' => 'N',
	],
	'vm_uuid'=>[
		'value'=>function ($data) {return $data->getExternalItem(['VMWare.UUID']);},
	],
	//кто работает на ОС сейчас и работал недавно — то же, что блок «Входы пользователей» в карточке.
	'lastThreeLogins' => [
		'preparePage'=>[LoginJournal::class,'loadLastThreeLogins'],
		'value' => function ($data) use ($renderer) {
			$items=[];
			foreach ($data->lastThreeLogins as $logon)
				$items[]=$renderer->render('/login-journal/item-user',['model'=>$logon,'suffix'=>'','static_view'=>true]);
			return implode('<br />',$items);
		},
	],
];
