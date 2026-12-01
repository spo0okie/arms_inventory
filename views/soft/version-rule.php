<?php

use app\models\Soft;
use app\models\Tags;
use kartik\select2\Select2;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;

$this->title = $rule->isNewRecord ? 'Новое правило тегирования версий' : 'Правило тегирования версий';
$selected = is_string($rule->format) ? $rule->format : '';
$tags = Tags::find()->where(['archived'=>0])->orderBy('name')->all();
?>
<h1><?= Html::encode($this->title) ?></h1>
<?= Html::beginForm() ?>
	<?= Html::errorSummary($rule) ?>
	<div class="mb-2">
		<?= Html::label('Программные продукты', 'rule-products') ?>
		<?= Select2::widget([
			'name'=>'soft_ids',
			'value'=>array_filter($rule->soft_ids, 'is_scalar'),
			'data'=>Soft::fetchNames(),
			'options'=>['id'=>'rule-products','multiple'=>true,'placeholder'=>'Выберите продукты','required'=>true],
		]) ?>
	</div>
	<?= Html::label('Тег', 'rule-tag') ?>
	<?= Html::dropDownList('tag_id', $rule->tag_id, ArrayHelper::map($tags,'id','name'), [
		'id'=>'rule-tag','class'=>'form-select w-auto mb-2','prompt'=>'Выберите тег','required'=>true,
	]) ?>
	<?= $this->render('_version_conditions', [
		'selected'=>$selected, 'conditions'=>is_array($conditions) ? $conditions : [],
		'formatName'=>'format', 'conditionsName'=>'conditions', 'idPrefix'=>'rule-', 'tagging'=>true,
	]) ?>
	<?= Html::submitButton('Сохранить правило',['class'=>'btn btn-primary']) ?>
	<?= Html::a('Отмена',$returnUrl,['class'=>'btn btn-secondary']) ?>
<?= Html::endForm() ?>
