<?php

/**
 * Это рендер списка АРМов, вынесен отдельным файлом, т.к. нужен много где:
 * в списке АРМов
 *
 */


/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

use app\components\ExpandableCardWidget;
use app\components\ListObjectsWidget;
use app\components\ModelFieldWidget;
use app\components\TagsWidget;
use app\helpers\ArrayHelper;
use app\helpers\QueryHelper;
use app\models\Comps;
use app\models\CompsSearch;
use app\models\Manufacturers;
use app\models\Segments;
use app\models\Techs;
use yii\helpers\Html;



use app\components\widgets\page\ModelWidget;
if(!isset($static_view))$static_view=false;
$renderer = $this;
$manufacturers= Manufacturers::fetchNames();

//фильтр "ОС / софт" ищет по os|raw_soft|raw_hw (CompsSearch); если он заполнен,
//готовим PHP-зеркало этого поиска, чтобы показать в ячейке именно найденные строки отпечатков.
//В контекстах без фильтра (карточки soft/lic-*/maintenance-*) ячейка рендерится по классике
$osFilter=($searchModel??null) instanceof CompsSearch ? trim((string)($searchModel->os??'')) : '';
$osMatcher=strlen($osFilter) && QueryHelper::hasPositiveTokens($osFilter)
	? QueryHelper::stringMatcher($osFilter)
	: null;
$armsColumns=include __DIR__.'/../techs/columns.php';
$armStatus=$armsColumns['state_id'];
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
	'arm_state' => array_merge($armsColumns['state_id'],[
		'value' => function ($data) use ($renderer) {
			return $data?->arm?->state?->renderItem($renderer);
		},
	]),
	'ip' => [
		'value' => function ($data) use ($renderer) {
			if (is_object($data)) {
				// Имя ОС уже видно в строке, поэтому исключаем его из подписи IP.
				$content=ListObjectsWidget::inline($data->netIps,static function($ip) use ($data) {
					$name=strtolower($ip->name??'');
					$sname=$ip->text_addr.(trim($name) && $name!=strtolower($data->name) && $name!=strtolower($data->fqdn)?' ('.$ip->name.')':'');
					return ['static_view'=>true,'name'=>$sname];
				},'<br />');
				return ExpandableCardWidget::widget(['content'=>$content]);
			}
			return null;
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
	'tags' => [
		'filter' => false,
		'value' => static fn(Comps $model) => TagsWidget::widget(['model' => $model]),
	],
	'segments' => [
		'filterAttribute' => 'segmentId',
		'filter' => ($searchModel ?? null) instanceof CompsSearch ? Segments::fetchNames() : false,
		// Переносим сегменты целиком, расстояние между ними задаёт контейнер.
		'value' => static function (Comps $model, $key, $index, $column) {
			// Скрытая колонка не вызывает загрузку, видимая готовит сразу текущую страницу.
			static $loaded = false;
			if (!$loaded) {
				Comps::loadSegments($column->grid->dataProvider->getModels());
				$loaded = true;
			}
			return ListObjectsWidget::inline(
				$model->segments, [], '', '<div class="d-flex flex-wrap gap-1 text-nowrap">{items}</div>'
			);
		},
	],
	'raw_hw' => [
		'value' => function ($data) use ($manufacturers) {
			if (is_object($data)) {
				/** @var Comps $data */
				return $this->render('/hwlist/shortlist',['model'=>$data->hwList,'comp_id'=>$data->id,'vm'=>$data->ignore_hw]);
			}
			return null;
		},
	],
	'raw_soft' => [
		'value'=>static function (Comps $comp) {
			return ExpandableCardWidget::widget([
				'content'=>implode('<br />', array_map([Html::class,'encode'], $comp->rawSoftLines)),
			]);
		},
	],
	'os' => [
		'label' => 'ОС / софт',
		'value' => function ($data) use ($osMatcher) {
			$os=$data->os;
			//при заполненном фильтре показываем строки отпечатков, в которые он попал;
			//если попаданий нет (совпадение было в самом os или поперек JSON-синтаксиса) - классика
			if (!is_null($osMatcher) && count($found=array_unique(array_filter($data->rawSearchLines,$osMatcher)))) {
				return ExpandableCardWidget::widget([
					'content'=>implode('<br />',array_map([Html::class,'encode'],$found))
				]);
			}
			return $os;
		},
	],
	'mac' => [
		'value'=>function ($data) {return ExpandableCardWidget::widget([
			'content'=> Html::tag(
				'span',
				Techs::formatMacs($data->mac,'<br />'),
				['class'=>'mac_address']
			)
		]);},
	],
	'raw_version',
	'updated_at',
	'comment',
	'effectiveMaintenanceReqs' => [
		'value' => function ($data) {
			/** @var $data Comps */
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
			foreach ($data->licItems as $item) $items[]=$item->renderItem($renderer);
			foreach ($data->licGroups as $item) $items[]=$item->renderItem($renderer);
			foreach ($data->licKeys as $item) $items[]=$item->renderItem($renderer);
			return count($items)?ExpandableCardWidget::widget(['content'=>implode('<br>',$items),'cardClass'=>'line-br']):'';
		},
	],
	'ignore_hw'=>[
		'class' => '\kartik\grid\BooleanColumn',
		'trueLabel' => 'Y',
		'falseLabel' => 'N',
	],
	'vm_uuid'=>[
		'value'=>function ($data) {return $data->getExternalItem(['VMWare.UUID']);},
	],
	//кто работает на ОС сейчас и работал недавно — то же, что блок «Входы пользователей» в карточке.
	//Колонка по умолчанию скрыта: это запрос на каждую строку
	'lastThreeLogins' => [
		'value' => function ($data) use ($renderer) {
			$items=[];
			foreach ($data->lastThreeLogins as $logon)
				$items[]=$renderer->render('/login-journal/item-user',['model'=>$logon,'suffix'=>'','static_view'=>true]);
			return implode('<br />',$items);
		},
	],
];
