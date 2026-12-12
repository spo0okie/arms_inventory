<?php

namespace app\types;

use app\generation\context\AttributeContext;
use app\models\base\ArmsModel;
use app\models\NetIps;
use yii\helpers\Html;
use yii\web\View;

class IpsType extends IpType
{
	/** Начальный режим табличной колонки. */
	public const GRID_WRAP_MODE = 'list';

	public static function name(): string
	{
		return 'ips';
	}

	/** В таблице каждый адрес остаётся отдельным элементом и без специального рендера IP. */
	public function renderOutput(View $view, ArmsModel $model, string $attribute, array $options=[]): mixed
	{
		if (!($options['gridItems']??false)) return parent::renderOutput($view,$model,$attribute,$options);
		$lines=preg_split('/\R/u',(string)$model->$attribute,-1,PREG_SPLIT_NO_EMPTY);
		return array_map([Html::class,'encode'],$lines);
	}

	public function inputHint(): ?string
	{
		return 'В каждой строке — один IPv4-адрес (<b>192.168.1.10</b>) '
			.'или сеть с маской (<b>192.168.1.0/24</b>). '
			.'Некорректные строки при сохранении отбрасываются.';
	}

	public function renderInput(\app\components\Forms\ActiveField $field, array $options = []): mixed
	{
		return $field->textInput();
	}
	
	public function generate(AttributeContext $context): mixed
	{
		// Режим пустых значений
		if ($context->empty) {
			return $context->isNullable() ? null : '';
		}
		
		// Детерминированная генерация с изолированным RNG
		$rng = $context->randomizer();
		
		$min = $context->min ?? 16;
		$max = $context->max ?? 128;
		$count = $rng->getInt(intdiv($min, 16), intdiv($max, 16));
		$result = [];
		
		for ($i = 0; $i < $count; $i++) {
			// Создаём новый randomizer для каждого IP с уникальным seed
			$ipContext = new AttributeContext(
				attribute: $context->attribute . '_ip_' . $i,
				empty: $context->empty,
				model: $context->model,
				generationContext: $context->generationContext,
			);
			$result[] = $this->generatePrivateIP($ipContext->randomizer());
		}

		return implode("\n", $result);
	}
}
