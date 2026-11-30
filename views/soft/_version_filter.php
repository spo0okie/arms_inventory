<?php

use yii\helpers\Html;

/** @var \app\models\Soft $model */
/** @var \app\models\CompsSearch $searchModel */
$key = is_string($searchModel->versionFormat) ? $searchModel->versionFormat : '';
$conditions = $searchModel->versionConditions[$key] ?? [];
$formName = $searchModel->formName();
$route = Yii::$app->request->queryParams;
// Сохраняем остальные фильтры таблицы и возвращаемся на первую страницу.
unset($route['r'], $route['page'], $route[$formName]['versionFormat'], $route[$formName]['versionConditions']);
$route[0] = '/soft/view';
$route['id'] = $model->id;
?>
<?= Html::beginForm($route, 'get', ['class'=>'mb-3']) ?>
	<?= $this->render('_version_conditions', [
		'model'=>$model, 'selected'=>$key, 'conditions'=>is_array($conditions) ? $conditions : [],
		'formatName'=>$formName.'[versionFormat]', 'conditionsName'=>$formName.'[versionConditions]',
		'idPrefix'=>'soft-version-', 'tagging'=>false,
	]) ?>
	<?= Html::submitButton('Применить', ['class'=>'btn btn-primary']) ?>
	<?= Html::error($searchModel, 'versionFormat', ['class'=>'text-danger']) ?>
<?= Html::endForm() ?>
