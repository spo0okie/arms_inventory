<?php

use app\components\Forms\ArmsForm;
use app\components\llm\LlmClient;
use app\components\softHub\Proposal;
use app\models\SoftLists;
use yii\helpers\Html;
use yii\helpers\Url;


/* @var $this yii\web\View */
/* @var $model app\models\Soft */
/* @var $form yii\widgets\ActiveForm */
if (!isset($modalParent)) $modalParent=null;

$model->addItem($model->add_item);
?>

<div class="soft-form">

    <?php $form = ArmsForm::begin(['model'=>$model]); ?>

	<div class="row">
		<div class="col-md-6">
			<?= $form->field($model, 'manufacturers_id')->select2() ?>
			
			<?= $form->field($model, 'descr')->textInput(['maxlength' => true]) ?>
			<?= $form->field($model, 'soft_lists_ids')->checkboxList(SoftLists::listAll(), ['multiple' => true]) ?>

			<h3>Распознавание установленного ПО</h3>
			
			<?= $form->field($model, 'items')->textAutoresize(['rows'=>3]) ?>
			<?= $form->field($model, 'additional')->textAutoresize(['rows'=>3]) ?>
			<?= $form->field($model, 'parents_ids')->select2() ?>

			<?= Html::submitButton('Сохранить', ['class' => 'btn btn-success']) ?>
			<?php if (!$model->isNewRecord && !Yii::$app->user->isGuest && Proposal::isShared(Yii::$app->db, $model->id)) { ?>
				<?= Html::button('Предложить хабу', ['class'=>'btn btn-outline-primary soft-hub-propose',
					'data-url'=>Url::to(['/soft-hub-proposal/create','id'=>$model->id])]) ?>
				<div class="form-text">Общие поля меняются через ревью. Заметки и списки остаются локальными.</div>
			<?php } ?>
		</div>
		<div class="col-md-6">
			<?= $form->field($model, 'comment') ?>
			<?= $form->field($model, 'notepad')->text() ?>
			<?= $form->field($model, 'links')->textAutoresize(['rows'=>2]) ?>
			<?php if (LlmClient::available() && !Yii::$app->user->isGuest &&
				(Yii::$app->user->can('edit') || Yii::$app->user->can('edit-soft') || Yii::$app->user->can('admin'))) { ?>
				<?= Html::button('Предложить описание и правило', [
					'id'=>'btn-generate', 'class'=>'btn btn-secondary', 'type'=>'button',
					'data-url'=>Url::to(['/soft-hub-review/suggest']), 'data-id'=>(int)$model->id,
					'data-timeout'=>(LlmClient::timeout('extended')+5)*1000,
				]) ?>
				<div class="mt-2 soft-ai-status" role="status" aria-live="polite"></div>
				<pre class="text-wrap text-break soft-ai-preview"></pre>
			<?php } ?>
		</div>
	</div>
	
	<?php ArmsForm::end(); ?>
</div>

<?php
$js = <<<'JS'
jQuery('.soft-form .soft-hub-propose').off('click.proposal').on('click.proposal', function() {
	const form = jQuery(this).closest('form');
	const post = jQuery('<form>', {method: 'post', action: jQuery(this).data('url')});
	const add = (name, value) => jQuery('<input>', {type: 'hidden', name, value}).appendTo(post);
	add(yii.getCsrfParam(), yii.getCsrfToken());
	add('kind', form.data('hubAi') ? 'ai' : 'manual');
	for (const key of ['descr', 'comment', 'items', 'additional', 'links']) {
		const input = form.find('[name="Soft['+key+']"]');
		if (input.length) add('Soft['+key+']', input.val());
	}
	post.appendTo(document.body).get(0).submit();
});
jQuery('.soft-form #btn-generate').off('click.softHub').on('click.softHub', function() {
	const button = jQuery(this);
	const form = button.closest('form');
	const status = form.find('.soft-ai-status');
	const preview = form.find('.soft-ai-preview').empty();
	const manufacturer = form.find('#soft-manufacturers_id').val();
	const name = form.find('#soft-descr').val();
	if (!name || !manufacturer) {
		status.text('Укажите наименование ПО и разработчика.');
		return;
	}
	const initial = form.serialize();
	button.prop('disabled', true).attr('aria-busy', 'true');
	status.text('Получаю предложение…');
	jQuery.ajax({
		type: 'POST', url: button.data('url'), timeout: button.data('timeout'), dataType: 'json',
		data: {manufacturer, name, id: button.data('id')}
	}).done(function(resp) {
		if (resp.error) {
			status.text(resp.error);
			return;
		}
		if (initial !== form.serialize()) {
			status.text('Поля изменились за время запроса. Ответ не применён.');
			return;
		}
		let count = 0;
		for (const key of ['comment', 'notepad', 'links', 'items']) {
			const field = form.find('#soft-'+key);
			if (field.length && !field.val() && resp.data[key]) {
				field.val(resp.data[key]).trigger('input').trigger('change');
				count++;
			}
		}
		preview.text(JSON.stringify(resp.result, null, 2));
		if (count) form.data('hubAi', true);
		status.text(count ? 'Заполнены только пустые поля. Проверьте предложение перед сохранением.' :
			'Ответ ниже. Поля оставлены без изменений.');
	}).fail(function(xhr, textStatus) {
		status.text(textStatus === 'timeout' ? 'Время ожидания истекло. Поля не изменены.' :
			'Сервис ИИ недоступен. Поля не изменены.');
	}).always(function() {
		button.prop('disabled', false).removeAttr('aria-busy');
	});
});
JS;
$this->registerJs($js);
