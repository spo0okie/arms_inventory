<?php

use app\components\ListObjectsWidget;
use app\components\LinkObjectWidget;
use app\components\ModelFieldWidget;
use app\components\widgets\page\ModelWidget;
use yii\helpers\Html;

/**
 * Карточка DNS-имени для view и tooltip.
 *
 * @var yii\web\View $this
 * @var app\models\DnsNames $model
 * @var bool $static_view
 */

if (!isset($static_view)) $static_view = false;
?>

<div class="dns-names-card">

	<h1 class="text-monospace">
		<?= LinkObjectWidget::widget([
			'model' => $model,
			'static' => $static_view,
			'confirmMessage' => 'Действительно удалить это DNS-имя?',
		]) ?>
	</h1>

	<?php
	$rows = [];
	foreach (['domain_id', 'host', 'comment'] as $field) {
		$rows[] = ModelFieldWidget::renderFieldRow(
			$model,
			$field,
			['item_options' => ['static_view' => $static_view]]
		);
	}
	echo Html::tag('p', implode('<br />', array_filter($rows)));

	//адреса с узлами, к которым они привязаны: к чему относится имя, выводится
	//именно отсюда (собственных ссылок на узлы и сервисы у имени нет)
	$ips = ListObjectsWidget::inline($model->netIps, glue: '<br />', itemRenderer: static function($ip) use ($static_view) {
		$nodes = array_merge($ip->comps, $ip->techs);
		return ModelWidget::widget(['model' => $ip, 'options' => ['static_view' => $static_view]])
			. ListObjectsWidget::inline($nodes, ['static_view' => $static_view], ', ',
				' <span class="opacity-75">&rarr;</span> {items}');
	});
	if ($ips!=='') {
		echo Html::tag('h4', ModelFieldWidget::renderFieldTitle($model, 'netIps'));
		echo Html::tag('p', $ips);
	} else {
		echo Html::tag('p', ModelFieldWidget::renderFieldTitle($model, 'netIps') . ': '
			. Html::tag('span', 'ни на что не указывает', ['class' => 'opacity-75']));
	}

	//цепочка имя → адрес → проброс → узел: куда на самом деле ведёт имя
	echo $this->render('/aces/forwards', [
		'models' => $model->forwardsOut, 'owner' => $model, 'attribute' => 'forwardsOut', 'static_view' => $static_view,
	]);
	?>

</div>
