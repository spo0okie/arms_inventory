<?php

use app\models\Tags;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;

$this->title = 'Правило тегирования — '.$model->descr;
$selected = is_string($rule->format) ? $rule->format : '';
$tags = Tags::find()->where(['archived'=>0])->orderBy('name')->all();
?>
<h1><?= Html::encode($this->title) ?></h1>
<?= Html::beginForm() ?>
	<?= Html::errorSummary($rule) ?>
	<?= Html::label('Тег', 'rule-tag') ?>
	<?= Html::dropDownList('tag_id', $rule->tag_id, ArrayHelper::map($tags,'id','name'), [
		'id'=>'rule-tag','class'=>'form-select w-auto mb-2','prompt'=>'Выберите тег','required'=>true,
	]) ?>
	<?= $this->render('_version_conditions', [
		'model'=>$model, 'selected'=>$selected, 'conditions'=>is_array($conditions) ? $conditions : [],
		'formatName'=>'format', 'conditionsName'=>'conditions', 'idPrefix'=>'rule-', 'tagging'=>true,
	]) ?>
	<?= Html::submitButton('Сохранить правило',['class'=>'btn btn-primary']) ?>
	<?= Html::a('Отмена',['view','id'=>$model->id,'tab'=>'version-rules'],['class'=>'btn btn-secondary']) ?>
<?= Html::endForm() ?>
