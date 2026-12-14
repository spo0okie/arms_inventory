<?php

use app\models\SoftTagDecision;
use yii\helpers\Html;

/** @var SoftTagDecision|null $decision */
/** @var int $tagId */
/** @var int $compId */
/** @var int $softId */
/** @var string $version */
/** @var string $from */

// До первого ручного решения статус вычисляется без записи в БД.
$status = SoftTagDecision::STATUSES[$decision->status ?? SoftTagDecision::DEFAULT_STATUS];
$options = [
	'class'=>'badge text-wrap bg-'.$status['color'],
	'title'=>$decision->comment ?? '',
	'data-pjax'=>'0',
];
if (empty(Yii::$app->params['useRBAC']) || Yii::$app->user->can('edit') || Yii::$app->user->can('edit-tags')) {
	echo Html::a($status['label'], ['/tags/decision', 'tagId'=>$tagId, 'compId'=>$compId,
		'softId'=>$softId, 'version'=>$version, 'from'=>$from,
		'pending'=>$from === 'tags' ? Yii::$app->request->get('pending') : null], $options);
} else {
	echo Html::tag('span', $status['label'], $options);
}
if ($decision) {
	echo ' '.\app\components\HistoryWidget::widget([
		'model'=>$decision, 'prefix'=>'', 'showUser'=>false, 'showDate'=>false,
		'iconOptions'=>['title'=>'История решения', 'data-pjax'=>'0'],
	]);
}
