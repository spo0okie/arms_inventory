<?php

use yii\helpers\Html;
use kartik\grid\GridView;

/* @var $this yii\web\View */
/* @var $searchModel app\modules\schedules\models\SchedulesEntriesSearch */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = 'Schedules Days';
//крошки собираются автоматически в layout (views/layouts/main.php)
?>
<div class="schedules-days-index">

    <h1><?= Html::encode($this->title) ?></h1>

    <p>
        <?= Html::a('Create Schedules Days', ['create'], ['class' => 'btn btn-success']) ?>
    </p>

    <?php // echo $this->render('_search', ['model' => $searchModel]); ?>

    <?= GridView::widget([
        'dataProvider' => $dataProvider,
        'filterModel' => $searchModel,
        'columns' => [
            ['class' => 'yii\grid\SerialColumn'],

            'id',
            'schedule_id',
            'date',
            'schedule',
            'comment',
            //'created_at',

            // У отдельного интервала нет действия view. Удаление доступно в редакторе расписания.
            ['class' => 'yii\grid\ActionColumn', 'template' => '{update}'],
        ],
    ]); ?>


</div>
