<?php

use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $model app\models\Acls */

$this->title = 'Редактирование списка доступа';

$this->render('breadcrumbs',['model'=>$model]);

$this->params['breadcrumbs'][] = $this->title;
Url::remember();

?>
<div class="acls-update">

    <h1><?= Html::encode($this->title) ?><?= \app\components\CopyObjectWidget::widget([
		'model'=>$model,
		//Для нескольких ACE кнопка открывает существующую группу.
		'copyHint'=>count($model->aces)>1 ? 'Редактировать ресурсы группы' : null,
	]) ?></h1>

    <?= $this->render('_form2', [
        'model' => $model,
    ]) ?>

</div>
