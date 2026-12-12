<?php

use app\components\gridColumns\ColumnWrap;
use app\models\NetDomains;
use yii\helpers\Html;
use kartik\grid\GridView;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = NetDomains::$titles;
//крошки собираются автоматически в layout (views/layouts/main.php)
$renderer=$this;
?>
<div class="net-domains-index">

    <h1><?= Html::encode($this->title) ?></h1>

    <p>
        <?= Html::a('Создать', ['create'], ['class' => 'btn btn-success']) ?>
    </p>

    <?= GridView::widget([
        'dataProvider' => $dataProvider,
        'columns' => [
            //['class' => 'yii\grid\SerialColumn'],

            //'id',
            [
                'attribute'=>'name',
                'format'=>'raw',
                'value'=>function($data) use ($renderer){
                    return $renderer->render('item',['model'=>$data]);
                }
            ],
            [
                'attribute'=>'comment',
                'format'=>'ntext',
                // В обычном GridView режим наследуем из метаданных домена.
                'headerOptions'=>ColumnWrap::headerOptions('net-domains-index','comment',new NetDomains()),
            ],

            //['class' => 'yii\grid\ActionColumn'],
        ],
    ]); ?>
</div>
