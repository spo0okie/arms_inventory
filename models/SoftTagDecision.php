<?php

namespace app\models;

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
			'status'=>['Статус', 'typeClass'=>\app\types\TagValueType::class],
			'comment'=>['Обоснование', 'typeClass'=>\app\types\TextType::class],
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
