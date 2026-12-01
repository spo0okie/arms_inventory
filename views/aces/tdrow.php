<?php

use app\components\ListObjectsWidget;
use app\components\widgets\page\ModelWidget;
use app\models\Aces;

/* @var $this yii\web\View */
/* @var $model app\models\Aces */

$deleteable=true; //тут переопределить возможность удаления элемента
if (!isset($static_view)) $static_view=false;

$items=array_merge($model->users,$model->comps,$model->netIps);

$accessTypes=[];

foreach ($model->accessTypes as $accessType)
	$accessTypes[]=$accessType->name;

if (!count($accessTypes)) $accessTypes[]= Aces::$noAccessName;
?>

<td class="ACE access">
	<?= ModelWidget::widget(['model'=>$model, 'name'=>implode(', ',$accessTypes), 'show_delete'=>!$static_view]) ?>
</td>

<td class="ACE objects">
	<?= $items ? ListObjectsWidget::inline($items,['static_view'=>true],'<br />') : '- не задано -' ?>
</td>






