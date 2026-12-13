<?php

/** @var yii\web\View $this */
/** @var app\models\Techs $model */

// В одиночный акт входит только выбранное устройство, даже если у него есть комплектующие.
echo $this->render('act',['model'=>$model,'techs'=>[$model]]);

