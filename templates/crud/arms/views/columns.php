<?php

/** @var yii\gii\generators\crud\Generator $generator */

/** @var app\models\base\ArmsModel $model */
$model=new $generator->modelClass();
$nameAttribute=$generator->getNameAttribute();
echo "<?php\n";
?>

/** Колонки общего списка модели <?= $generator->modelClass ?>. */
return [
<?php
foreach ($generator->getColumnNames() as $attribute) {
	$field=var_export($attribute,true);
	echo "\t".$field;
	// Для name DynaGrid сам выбирает ItemColumn. Сохраняем ссылку и для title или первичного ключа.
	if ($attribute===$nameAttribute && $attribute!=='name') {
		echo " => ['class'=>\\app\\components\\gridColumns\\ItemColumn::class]";
	} elseif (!isset($model->getAttributeData($attribute)['ref'])) {
		try {
			$model->getAttributeTypeClass($attribute);
		} catch (Exception $e) {
			// У поля без типа нет рендера ModelFieldWidget. Выводим экранированный текст без догадок о связи.
			echo " => ['value'=>$field, 'format'=>'text', 'wrapMode'=>'inline']";
		}
	}
	echo ",\n";
}
?>
];
