<?php

use app\components\ListObjectsWidget;
use app\components\UrlListWidget;
use app\components\widgets\page\ModelWidget;
use app\models\Services;
use kartik\grid\GridView;

/* @var $this yii\web\View */
/* @var $searchModel app\models\ServicesSearch */
/* @var $dataProvider yii\data\ActiveDataProvider */

$columns??=Services::$defaultColumns;

// У GridView фиксированные колонки. Берём расчёты из общего списка только для выбранных итогов.
$serviceColumns=require __DIR__.'/columns.php';
$rows=$dataProvider->getModels();

//формируем список столбцов для рендера
$render_columns=[];
foreach ($columns as $column) {
	// У обычного GridView нет этапа preparePage. Связи нужны уже при расчёте итогов.
	if (reset($rows) instanceof Services && isset($serviceColumns[$column]['preparePage'])) {
		$serviceColumns[$column]['preparePage']($rows);
	}
	switch ($column) {
		case 'name':
			$render_columns[] = [
				'attribute' => 'name',
				//'header' => 'Инв. номер',
				'format' => 'raw',
				'value' => static function ($data) {
					// Обычный GridView выводит услугу вне DynaGridWidget.
					return ModelWidget::widget(['model'=>$data,'options'=>['crop_site'=>true,'noDelete'=>true]]);
				},
				'contentOptions' => ['class' => $column . '_col']
			];
			break;
		
		case 'segment':
			$render_columns[] = [
				'attribute' => 'segment',
				//'header' => 'Инв. номер',
				'format' => 'raw',
				'value' => static function ($data) {
					return ModelWidget::widget(['model'=>$data->segmentRecursive,'options'=>['crop_site'=>true]]);
					
					/*return is_null($data->segment)?
						'<span class="fas fa-ban-circle"></span>Без польз. доступа':
						ModelWidget::widget(['model'=>$data->segment,'options'=>['crop_site'=>true]]);*/
				},
				'contentOptions' => ['class' => $column . '_col']
			];
			break;
		
		case 'description':
			$render_columns[] = [
				'attribute' => $column,
				//'header' => 'Инв. номер',
				'format' => 'raw',
				'value' => static function ($data) {
					return UrlListWidget::Widget(['list'=>$data->links]).' '.$data->description;
				},
				'contentOptions' => ['class' => $column . '_col']
			];
			break;
		
		case 'responsible':
			$render_columns[] = [
				'attribute' => $column,
				'header' => 'Отв., поддержка.',
				'format' => 'raw',
				'value' => static function ($data) {
					$people=$data->supportRecursive ?? [];
					if ($data->responsibleRecursive) $people=['responsible'=>$data->responsibleRecursive]+$people;
					return $people ? ListObjectsWidget::inline($people,static fn($user,$key)=>
						$key==='responsible' ? ['name'=>'<strong>'.$user->shortName.'</strong>'] : ['short'=>true]
					) : null;
				},
				'contentOptions' => ['class' => $column . '_col'],
				'footer'=>$serviceColumns[$column]['footer']($rows),
			];
			break;
		
		
		case 'arms':
		case 'comps':
		case 'techs':
		case 'places':
		case 'compsAndTechs':
			$config=[
				'attribute'=>$column,
				'format'=>'raw',
				'value'=>static function ($data) use ($column) {
					$models=$column==='compsAndTechs' ? array_merge($data->comps,$data->techs) : $data->$column;
					return $models ? ListObjectsWidget::inline($models,['short'=>true]) : null;
				},
				'contentOptions'=>['class'=>$column.'_col'],
			];
			if ($column==='compsAndTechs') {
				$config['header']='Оборуд./ПК';
				$config['footer']=$serviceColumns[$column]['footer']($rows);
			}
			$render_columns[]=$config;
			break;

		case 'sites':
			$render_columns[] = [
				'attribute' => $column,
				//'header' => 'Инв. номер',
				'format' => 'raw',
				'value' => static function ($data) {
					$output = [];
					if (is_array($data->sitesRecursive)) foreach ($data->sitesRecursive as $site)
						$output[] = ModelWidget::widget(['model'=>$site,'options'=>['short'=>true]]);
					return count($output) ? implode(' ', $output) : null;
				},
				'contentOptions' => ['class' => $column . '_col']
			];
			break;
		
		
		case 'providingSchedule':
		case 'supportSchedule':
			// Расписание совпадает с основным списком, оформление ячейки задаёт GridView.
			$render_columns[] = [
				'attribute' => $column,
				'format' => 'raw',
				'value'=>$serviceColumns[$column]['value'],
				'contentOptions' => ['class' => $column . '_col']
			];
			break;
		
		default:
			$render_columns[] = $column;
		
	}
}

echo GridView::widget([
	'dataProvider' => $dataProvider,
	'filterModel' => $searchModel,
	'columns' => $render_columns,
	'showFooter' => (bool)array_filter(array_column($render_columns,'footer')),
]);


