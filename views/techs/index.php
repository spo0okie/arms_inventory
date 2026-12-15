<?php

use app\components\DynaGridWidget;
use app\components\ShowArchivedWidget;
use yii\helpers\Html;


\yii\helpers\Url::remember();

/* @var $this yii\web\View */
/* @var $searchModel app\models\TechsSearch */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $switchArchivedCount int|null */

// Оба списка используют один грид. У рабочих мест есть дополнительные колонки.
$columnsFile = Yii::$app->controller?->action?->id === 'arms'
	? __DIR__.'/../arms/columns.php'
	: __DIR__.'/columns.php';
$this->title = \app\models\Techs::$title;
//крошки собираются автоматически в layout (views/layouts/main.php)
$this->params['layout-container'] = 'container-fluid';

?>
<div class="techs-index">

	<?= DynaGridWidget::widget([
		'id' => 'techs-index',
		'header' => Html::encode($this->title),
		'columns' => require $columnsFile,
		'defaultOrder' => ['attach','num','model','sn','mac','ip','state','user','place','inv_num','comment'],
		'createButton' => Html::a('Добавить', ['create'], ['class' => 'btn btn-success']),
		'dataProvider' => $dataProvider,
		'filterModel' => $searchModel,
		'toolButton'=>Html::tag('span',ShowArchivedWidget::forGrid($searchModel,$dataProvider,$switchArchivedCount??null),['class'=>'p-2']),
	]) ?>

</div>
