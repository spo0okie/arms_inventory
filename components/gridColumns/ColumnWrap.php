<?php

namespace app\components\gridColumns;

use app\components\assets\DynaGridWidgetAsset;
use app\models\base\ArmsModel;
use app\models\ui\UiTablesCols;
use Yii;

/** Общие правила переноса в DynaGrid, GridView и заголовках обычных таблиц. */
final class ColumnWrap
{
	/**
	 * Определяет режим и возможность вывода списком без чтения строк провайдера.
	 * Для object.segments источником метаданных служит сама ОС.
	 * @return array{0:string|false,1:bool}
	 */
	public static function defaults(?ArmsModel $model, string $attribute, string|false|null $wrapMode=null): array
	{
		if ($wrapMode===false) return [false,false];
		$data=[];
		$target=null;
		$multiple=false;
		$typeMode=null;
		if ($model) {
			[$model,$attribute]=$model->getLinkedAttr($attribute);
			$data=$model->getAttributeData($attribute)??[];
			$link=$model->attributeIsLink($attribute) ? $attribute : $model->attributeIsLoader($attribute);
			if (isset($data['ref'])) {
				$target=$data['ref'];
				$multiple=$data['refMulti']??false;
			} elseif ($link) {
				$target=$model->attributeLinkClass($link);
				$multiple=str_ends_with($link,'_ids');
			} else {
				// У вычисляемой колонки поиска может отсутствовать тип.
				try {
					$typeMode=$model->getAttributeTypeClass($attribute)::GRID_WRAP_MODE;
				} catch (\Exception $e) {
					$typeMode=null;
				}
				$multiple=$typeMode==='list';
			}
		}
		// Только коллекции наследуют предпочтения связанной модели.
		$relationMode=$multiple && $target ? ($target::$listWrapMode??'list') : null;
		$mode=$wrapMode ?? $data['wrapMode'] ?? $relationMode ?? $typeMode ?? 'inline';
		return [$mode,$multiple || $mode==='list'];
	}

	/**
	 * Возвращает HTML-атрибуты th. Персонализация привязана к внешнему гриду и полному пути.
	 * В ручной таблице достаточно передать режим и при необходимости указать множественность.
	 */
	public static function headerOptions(string $table, string $column, ?ArmsModel $model=null,
		?string $attribute=null, string|false|null $wrapMode=null, ?bool $multiple=null): array
	{
		[$default,$isList]=self::defaults($model,$attribute??$column,$wrapMode);
		if ($default===false) return ['data-wrap-mode'=>'off'];
		$multiple ??= $isList;
		$allowed=$multiple ? UiTablesCols::WRAP_MODES : ['inline','wrap'];
		if (!in_array($default,$allowed,true)) throw new \InvalidArgumentException("Недопустимый wrapMode для $table.$column");
		$saved=UiTablesCols::fetchWrapMode($table,$column);
		DynaGridWidgetAsset::register(Yii::$app->view);
		return [
			'data-wrap-table'=>$table,
			'data-wrap-column'=>$column,
			'data-wrap-default'=>$default,
			'data-wrap-mode'=>in_array($saved,$allowed,true) ? $saved : $default,
			'data-wrap-list'=>(int)$multiple,
			'data-wrap-save'=>(int)!Yii::$app->user->isGuest,
		];
	}
}
