<?php
/** Колонки самой привязки лицензии. Колонки объекта добавляет tabs.php. */

use app\models\links\LicLinks;
use kartik\editable\Editable;
use yii\helpers\Html;

return [
	'comment'=>[
		'class'=>'kartik\grid\EditableColumn',
		'label'=>'Комментарий',
		'editableOptions'=>static fn(LicLinks $model) => [
			'name'=>'comment',
			'header'=>'Комментарий',
			'format'=>Editable::FORMAT_LINK,
			'inputType' => Editable::INPUT_TEXT,
			'inlineSettings' => [
				'templateBefore'=>'<div class="kv-editable-form-inline d-flex w-100 g-0 m-0"><div class="mb-2">{loading}</div>',
			],
			'asPopover' => false,
			'value' => $model['comment'],
			'buttonsTemplate'=>'{submit}',
			'options' => [
				'class' => 'w-100',
				'placeholder'=>'Введите комментарий...',
				'pluginOptions'=>[
					'maxLength'=>255
				],
			],
			'containerOptions'=>['class'=>'row p-0 m-0'],
			'contentOptions'=>['class'=>'p-0 m-0'],
			'inputFieldConfig'=>['options'=>['class'=>'flex-grow-1']],
			'editableValueOptions'=>['class'=>'p-0 text-start kv-editable-link',],
			'formOptions' => [
				'action' => [
					'/lic-links/'.LicLinks::linksCtrlName($model->licType,$model->objType),
				]
			],
		],
	],
	'created_at'=>[
		'label'=>'Когда',
		'format'=>'raw',
		// Автор и редактор нужны только для видимой страницы.
		'preparePage'=>static function (array $rows) {
			LicLinks::loadRelatedModels($rows,'creator');
			LicLinks::loadRelatedModels($rows,'updater');
		},
		'value'=>static function(LicLinks $item){
			$value=Yii::$app->formatter->asDate($item->created_at);
			if (is_object($item->creator))
				$value.=' '.$item->creator->getShortName();
			
			$ttip='';
			if ($item->updated_at) {
				$ttip='Обновлено '. Yii::$app->formatter->asDate($item->updated_at);
				if (is_object($item->updater))
					$ttip.=' ('.$item->updater->getShortName().')';
			}
			if (strlen($ttip))
				$ttip='qtip_ttip="'.$ttip.'"';
			
			return '<span '.$ttip.'>'.$value.'</span>';
		},
	],
	
	'unlink'=>[
		'header'=>'<span class="fas fa-trash"></span>',
		'format'=>'raw',
		'value'=>static function(LicLinks $item){
			// Без обеих сторон привязки нельзя сформировать ссылку на отвязку.
			if (!$item->object || !$item->lic) return null;
			return Html::a('<span class="fas fa-trash"></span>',
				[
					'/lic-'.$item->licType.'/unlink',
					'id'=>$item->lic->id,
					$item->objType.'_id'=>$item->object->id
				],
				[
					'data'=>['method'=>'post','pjax'=>0,'confirm'=>'Отвязать лицензию от '.$item->objName.'?'],
					'qtip_ttip'=>'Удалить закрепление лицензии'
				]
			);
		},
	],
];
