<?php

namespace app\models;

use app\generation\context\AttributeContext;
use app\generation\context\GenerationContext;
use app\generation\ModelFactory;
use app\models\base\ArmsModel;

/** Решение администратора по конкретной версии продукта на ОС.
 * @property int $tag_id
 * @property int $comp_id
 * @property int $soft_id
 * @property string $version
 * @property string $status
 * @property string|null $comment
 */
class SoftTagDecision extends ArmsModel
{
	public static $title = 'Решение по установке ПО';
	public static $titles = 'Решения по установкам ПО';
	public static $nameAttr = 'version';

	public const SETS = ['vulnerability'=>'Обработка уязвимости'];
	public const DEFAULT_STATUS = 'open';
	public const STATUSES = [
		'open'=>['label'=>'Не обработано', 'color'=>'danger', 'processed'=>false],
		'in_progress'=>['label'=>'В работе', 'color'=>'primary', 'processed'=>false],
		'mitigated'=>['label'=>'Митигировано', 'color'=>'success', 'processed'=>true],
		'accepted'=>['label'=>'Риск принят', 'color'=>'warning text-dark', 'processed'=>true],
		'false_positive'=>['label'=>'Ложное срабатывание', 'color'=>'secondary', 'processed'=>true],
		'not_applicable'=>['label'=>'Неприменимо', 'color'=>'light text-dark border', 'processed'=>true],
	];

	public $linksSchema = [
		'tag_id'=>[Tags::class], 'comp_id'=>[Comps::class], 'soft_id'=>[Soft::class],
	];

	/** Таблица ручных решений. */
	public static function tableName()
	{
		return 'soft_tag_decisions';
	}

	/** Назначение решения в справке по модели. */
	public static function modelDescription(): string
	{
		return 'Статус обработки и обоснование решения по тегу для конкретной версии ПО на одной ОС.';
	}

	/** Фабрика заполняет ключ установки отдельно от полей, доступных форме. */
	public function afterGenerate(GenerationContext $context, array $options = []): void
	{
		parent::afterGenerate($context, $options);
		// В рабочем приложении эти поля задаёт контроллер. Явные значения теста сохраняем.
		foreach (['tag_id','comp_id','soft_id','version'] as $attribute) {
			if (array_key_exists($attribute, $options['overrides'] ?? [])) continue;
			ModelFactory::generateAttribute(new AttributeContext($attribute, $this, $context, required:true));
		}
	}

	/** Сохраняет решение вместе с записью истории. */
	public function transactions()
	{
		return [self::SCENARIO_DEFAULT=>self::OP_ALL];
	}

	/** Ключ установки задаётся на сервере и недоступен массовому присваиванию. */
	public function rules()
	{
		return [
			[['!tag_id','!comp_id','!soft_id','status'],'required'],
			['!version','string','max'=>512],
			['status','in','range'=>array_keys(self::STATUSES)],
			['comment','string','max'=>16000],
		];
	}

	/** Подписи полей формы и журнала. */
	public function attributeData()
	{
		return array_merge(parent::attributeData(), [
			'tag_id'=>['Тег'], 'comp_id'=>['ОС'], 'soft_id'=>['ПО'],
			'version'=>['Версия', 'typeClass'=>\app\types\StringType::class],
			'status'=>['Статус', 'typeClass'=>\app\types\ChoiceType::class,
				'fieldList'=>array_map(static fn($status)=>$status['label'], self::STATUSES),
				'hint'=>'В списке необработанных установок остаются статусы «Не обработано» и «В работе».'],
			'comment'=>['Обоснование', 'typeClass'=>\app\types\TextType::class,
				'hint'=>'Укажите причину решения и принятые меры для этой версии ПО на данной ОС.'],
		]);
	}

	/** Загружает решения одним запросом для карточки тега или продукта. */
	public static function forInstallations(array $filter): array
	{
		$result = [];
		foreach (self::find()->where($filter)->all() as $row) {
			$result[$row->tag_id][$row->comp_id][$row->soft_id][$row->version] = $row;
		}
		return $result;
	}
}
