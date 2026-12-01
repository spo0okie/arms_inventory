<?php

use yii\helpers\Html;
use app\components\LinkObjectWidget;
use app\components\ListObjectsWidget;
/* @var $this yii\web\View */
/* @var $model app\models\NetIps */

if (!isset($static_view)) $static_view=false;

?>

<h1 class="text-monospace">
	<?php // Стандартная шапка учитывает обратные связи и статический режим тултипа. ?>
	<?= LinkObjectWidget::widget([
		'model' => $model,
		'name' => Html::encode($model->sname),
		'static' => $static_view,
		'hideUndeletable' => false,
	]) ?>
</h1>

<?php
echo empty($model->name)?'':'<h4>'.\app\components\ModelFieldWidget::renderFieldValue($model,'name').'</h4>';
echo empty($model->comment)?'':\app\components\ModelFieldWidget::renderFieldValue($model,'comment');

// Общий список учитывает архивность при расстановке запятых между всеми типами привязок.
$objects=array_merge($model->comps,$model->techs,$model->users);

if ($objects) echo '<h4>'
	.ListObjectsWidget::inline($objects,template:
		\app\components\ModelFieldWidget::renderCompositeTitle($model,['comps','techs','users'],'Привязан к','span').': {items}'
	).'</h4><br />';

//DNS-имена, указывающие на адрес (помимо hostname узлов выше); кнопка — одна форма
//«выбери заведённое или введи новое»: привязывает либо создаёт с привязкой
$names=ListObjectsWidget::inline($model->dnsNames,['static_view'=>true]);
$dnsButton=$static_view?'':Html::a('<i class="fas fa-plus"></i> DNS-имя',
	['/dns-names/attach-ip','ips_id'=>$model->id],
	['class'=>'badge text-bg-success open-in-modal-form','data-reload-page-on-submit'=>1,
		'title'=>'Привязать заведённое DNS-имя или создать новое с этим адресом']);
if ($names!=='' || $dnsButton) {
	echo '<h4>'.\app\components\ModelFieldWidget::renderFieldTitle($model,'dnsNames',null,'span')
		.': '.$names.' '.$dnsButton.'</h4><br />';
}

?>

<?php /* пробросы: куда ведёт этот адрес как адрес входа и как он сам доступен снаружи */ ?>
<?= $this->render('/aces/forwards',[
	'models'=>$model->forwardsOut,'owner'=>$model,'attribute'=>'forwardsOut','static_view'=>$static_view,
]) ?>
<?= $this->render('/aces/forwards',[
	'models'=>$model->forwardsIn,'owner'=>$model,'attribute'=>'forwardsIn','static_view'=>$static_view,
]) ?>

<?php //на странице адреса доступы — вкладками, сеть — справа в шапке (view.php);
//здесь (тултип) — списками и компактной сводкой сети
if (!($header??false)) { ?>
	<?= $this->render('/acls/list',['models'=>$model->acls,'static_view'=>$static_view]) ?>
	<?= $this->render('/aces/list',['models'=>$model->aces,'static_view'=>$static_view]) ?>
	<?php if (is_object($model->network)) { ?>
		<hr>
		<?= $this->render('network',['model'=>$model]) ?>
	<?php } ?>
<?php }
