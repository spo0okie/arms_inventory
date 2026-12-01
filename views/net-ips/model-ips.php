<?php
use app\components\ListObjectsWidget;
/*
 * Этот файл должен отрендерить IP адреса суффиксом к comps/item или techs/item или users/item
 */


/* @var $this yii\web\View */
/* @var $model app\models\Comps */


if (!isset($options)) $options=[];
if (!isset($glue)) $glue=', ';
if (!isset($prefix)) $prefix=': ';
if (!isset($options['static_view'])) $options['static_view']=true;
echo ListObjectsWidget::inline($model->netIps,$options,$glue,$prefix.'{items}');
