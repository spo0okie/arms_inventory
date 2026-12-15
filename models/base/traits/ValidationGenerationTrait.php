<?php

namespace app\models\base\traits;

use app\generation\context\AttributeContext;
use app\generation\context\GenerationContext;
use app\generation\ModelFactory;
use app\models\base\ArmsModel;
use app\helpers\StringHelper;
use yii\validators\InlineValidator;

/**
 * ValidationGenerationTrait
 *
 * Трейт для обработки правил валидации и логики генерации в ArmsModel.
 * Содержит методы для применения бизнес-правил при генерации модели.
 */
trait ValidationGenerationTrait
{

	/**
	 * Вызывается после генерации атрибутов в ModelFactory.
	 * Применяет бизнес-правила, чтобы привести модель в валидное состояние до этапа валидации.
	 *
	 * @param GenerationContext $context Контекст генерации
	 * @param array             $options Generation options
	 * @return void
	 */
    public function afterGenerate(GenerationContext $context, array $options = []): void
    {
        $this->applyRequireOneOfRules($context, $options);
    }

	/**
	 * Проверяем что поле $attr у модели не заполнено
	 * @param $model
	 * @param $attr
	 * @return bool
	 */
	public static function attrIsEmpty($model,$attr) {
		if (StringHelper::endsWith($attr,'_ids')) {
			//такие аттрибуты это массивы, они должны содержать хоть один элемент
			if (!is_array($model->$attr)) return true; //не массив
			if (!count($model->$attr)) return true; //пустой
		}

		if (StringHelper::endsWith($attr,'_id')) {
			//такие аттрибуты это ссылки, они должны указывать на что-то отличное от нуля
			if (!is_numeric($model->$attr)) return true; //не число
			if (!($model->$attr>0)) return true; //ноль
		}

		return empty($model->$attr);
	}

    /**
     * Валидация того, что как минимум один из набора атрибутов не пустой.
     * @param string $attribute Attribute name
     * @param array $params Parameters with 'attrs' key containing attribute list
     * @return bool
     */
    public function validateRequireOneOf(string $attribute, array $params = []): bool
	{
        foreach ($params['attrs'] ?? [] as $attr) {
            // If at least one attribute is not empty, validation passes
            if (!static::attrIsEmpty($this, $attr)) {
                return true;
            }
        }

        // Add error to all attributes in the set
        foreach ($params['attrs'] ?? [] as $attr) {
            $this->addError($attr, $params['message'] ?? 'Как минимум один аттрибут должен быть заполнен');
        }

        return false;
    }

    /**
     * Заполняет случайное поле только в полностью пустой группе validateRequireOneOf.
     *
     * @param array $options Generation options
     */
    protected function applyRequireOneOfRules(GenerationContext $context, array $options = []): void
    {
		// Yii исключает правила других сценариев, например группового выбора ресурсов ACL.
		foreach ($this->getActiveValidators() as $validator) {
			if (!$validator instanceof InlineValidator) continue;
			$method=$validator->method;
			if ($method!=='validateRequireOneOf' && $method!==[$this,'validateRequireOneOf']) continue;
			$attrs=$validator->params['attrs']??[];
			if (!$attrs) continue;

			foreach ($attrs as $attr) {
				// Переходим к следующему правилу, сохраняя значение из роли или overrides.
				if (!static::attrIsEmpty($this, $attr)) continue 2;
			}

			// Выбираем случайный атрибут из набора для заполнения, остальные оставляем пустыми
			$attr=$context->pickRandomValue($attrs);

			$attrContext=new AttributeContext(
				attribute: $attr,
				empty: false,	//нужный атрибут заполняем
				model: $this,
				generationContext: $context
			);
			ModelFactory::generateAttribute($attrContext);
        }
    }



	/**
	 * Проверяет, что аттрибут или integer или их массив
	 * @param $attribute
	 */
	public function validateIntegerOrArrayOfInteger($attribute)
	{
		if (!is_int($this->$attribute) &&
			!(is_array($this->$attribute) &&
				count(array_filter($this->$attribute, 'is_int')) == count($this->$attribute))) {
			$this->addError($attribute, 'ID должен быть целым числом или массивом целых чисел');
		}
	}
}
