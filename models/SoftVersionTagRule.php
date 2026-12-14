<?php

namespace app\models;

use app\generation\context\GenerationContext;
use app\generation\ModelFactory;
use app\helpers\SoftwareVersionFilter;
use app\models\base\ArmsModel;
use app\types\StringType;
use app\types\TextType;
use Yii;
use yii\db\ActiveQuery;
use yii\db\Query;

/** Условие назначения тега установкам выбранных продуктов.
 * @property int[] $soft_ids
 * @property int $tag_id
 * @property string $format
 * @property string $conditions
 * @property Soft[] $soft
 * @property Tags $tag
 */
class SoftVersionTagRule extends ArmsModel
{
	public static $title = 'Правило тегирования версий';
	public static $nameAttr = 'id';
	public static $titles = 'Правила тегирования версий';
	public static $addButtonText = 'Добавить правило';

	public const PRODUCTS_TABLE = 'soft_version_tag_rule_products';

	public $linksSchema = [
		'soft_ids'=>[Soft::class, null, 'loader'=>'soft'],
		'tag_id'=>[Tags::class, 'fetchNamesParams'=>['activeOnly'=>true]],
	];

	private array $previousProductIds = [];

	/** Сохраняет правило и инициированный им рескан в одной транзакции. */
	public function transactions()
	{
		return [self::SCENARIO_DEFAULT=>self::OP_ALL];
	}

	/** Запоминает привязки до записи правила и обновления таблицы связей. */
	public function beforeSave($insert)
	{
		if (!parent::beforeSave($insert)) return false;
		$this->previousProductIds = $insert ? [] : $this->storedProductIds();
		return true;
	}

	/** Пересчитывает обнаружения у продуктов, которых коснулось изменение. */
	public function afterSave($insert, $changedAttributes)
	{
		parent::afterSave($insert, $changedAttributes);
		$current = $this->storedProductIds();
		$previous = $this->previousProductIds;
		$affected = $insert || $changedAttributes
			? array_unique(array_merge($previous, $current))
			: array_merge(array_diff($previous, $current), array_diff($current, $previous));
		foreach ($affected as $softId) Soft::rescanInstallations($softId);
	}

	/** Запоминает продукты, пока каскадное удаление ещё не удалило привязки. */
	public function beforeDelete()
	{
		if (!parent::beforeDelete()) return false;
		$this->previousProductIds = $this->storedProductIds();
		// В журнал удаления должны попасть связи до каскадной очистки.
		$this->soft_ids = $this->previousProductIds;
		return true;
	}

	/** Обновляет установки всех продуктов после удаления правила. */
	public function afterDelete()
	{
		parent::afterDelete();
		foreach ($this->previousProductIds as $softId) Soft::rescanInstallations($softId);
	}

	/** Читает актуальные привязки и сериализует изменения одного правила. */
	private function storedProductIds(): array
	{
		$db = static::getDb();
		$command = (new Query())->select('products.soft_id')->from(['rule'=>static::tableName()])
			->leftJoin(['products'=>self::PRODUCTS_TABLE], 'products.rule_id = rule.id')
			->where(['rule.id'=>$this->id])->createCommand($db);
		if ($db->driverName === 'mysql') {
			$params = $command->params;
			$command->setSql($command->getSql().' FOR UPDATE')->bindValues($params);
		}
		return array_values(array_filter($command->queryColumn()));
	}

	/** Таблица правил продукта. */
	public static function tableName()
	{
		return 'soft_version_tag_rules';
	}

	/** Описывает правило в справочнике моделей. */
	public static function modelDescription(): string
	{
		return 'Правило назначает тег обнаруженной установке ПО, если все условия совпали на версии одного пакета.';
	}

	/** Задаёт подписи, подсказки и типы полей для справки и API. */
	public function attributeData()
	{
		return array_merge(parent::attributeData(), [
			// TODO-REVIEW: подсказки формата и диапазона ожидают вычитки.
			'conditions'=>[
				'Условия',
				'hint'=>'Все сравнения и обе границы диапазона должны выполниться на одном пакете.',
				// В БД хранится JSON-строка; структуру проверяет валидатор правила.
				'typeClass'=>TextType::class,
			],
			'format'=>['Формат версии', 'hint'=>'Определяет порядок сравнения полной версии либо способ выделения её частей.',
				'typeClass'=>StringType::class],
			'soft_ids'=>['Программные продукты', 'hint'=>'ПО, к установкам которого применяется правило.',
				'placeholder'=>'Выберите продукты', 'typeClass'=>\app\types\LinkType::class],
			'tag_id'=>['Тег', 'hint'=>'Неархивный тег, который показывается у подходящей установки.', 'placeholder'=>'Выберите тег'],
		]);
	}

	/** Собирает отдельные правила с общими продуктами и тегом. */
	public static function fromCreateForm(array $post): array
	{
		$scope = (new static())->formName();
		$data = $post[$scope] ?? $post;
		$data = is_array($data) ? $data : [];
		// Индексы Yii обозначают строки, именованные поля — общие продукты и тег.
		$rows = array_filter($data, 'is_int', ARRAY_FILTER_USE_KEY);
		$tabular = $rows || array_key_exists('rules', $post);
		$rows = $rows ?: ($post['rules'] ?? [$data]);
		$rules = [];
		foreach (is_array($rows) && $rows ? $rows : [[]] as $row) {
			$rule = new static();
			$rule->load([$scope=>['soft_ids'=>$data['soft_ids'] ?? [], 'tag_id'=>$data['tag_id'] ?? null]
				+ (is_array($row) ? $row : [])]);
			$rule->loadHistoryComment($post);
			$rules[] = $rule;
		}
		if ($tabular && empty($post['rulesComplete'])) {
			$rules[0]->addError('conditions', 'Получена только часть формы. Уменьшите число правил и проверьте условия.');
		}
		return $rules;
	}

	/** Проверяет все строки и сохраняет всю группу правил в одной транзакции. */
	public static function saveGroup(array $rules): bool
	{
		if (!$rules || !\yii\base\Model::validateMultiple($rules)) return false;
		$transaction = static::getDb()->beginTransaction();
		try {
			foreach ($rules as $rule) {
				if (!$rule->save(false)) {
					$rule->addError('conditions', 'Не удалось сохранить правило.');
					$transaction->rollBack();
					return false;
				}
			}
			$transaction->commit();
			return true;
		} catch (\Throwable $e) {
			$transaction->rollBack();
			throw $e;
		}
	}

	/** Загружает поля Yii и преобразует условия выбранного формата в хранимый JSON. */
	public function load($data, $formName = null)
	{
		$scope = $formName ?? $this->formName();
		// Поддерживаем отправку ранее открытой формы с плоскими именами полей.
		if ($scope !== '' && !isset($data[$scope]) && isset($data['format'])) {
			$scope = '';
			$data += ['soft_ids'=>[], 'tag_id'=>null];
		}
		$fields = $scope === '' ? $data : ($data[$scope] ?? null);
		if (!is_array($fields) || !$fields) return false;
		if (isset($fields['format']) && !is_string($fields['format'])) $fields['format'] = '';
		if (is_array($fields['conditions'] ?? null)) {
			$conditions = $fields['conditions'][$fields['format'] ?? ''] ?? [];
			$fields['conditions'] = json_encode($conditions, JSON_THROW_ON_ERROR);
		} elseif (array_key_exists('format', $fields) && !isset($fields['conditions'])) {
			$fields['conditions'] = '[]';
		}
		return parent::load($fields, '');
	}

	/** Собирает действующие теги по версиям пакетов одной установки. */
	public static function matchingTags(array $rules, array $packages, string $os, ?array &$versions=null): array
	{
		$tags = [];
		$versions = [];
		$installed = array_unique(array_column($packages, 'version'));
		foreach ($rules as $rule) {
			if (!$rule->tag || $rule->tag->archived) continue;
			foreach ($installed as $version) {
				if ($rule->matches($version, $os)) {
					$tags[$rule->tag_id] = $rule->tag;
					// Несколько правил могут совпасть с одной версией.
					$versions[$rule->tag_id][$version] = $version;
				}
			}
		}
		return $tags;
	}

	/** Проверяет тег, формат и условия до записи. */
	public function rules()
	{
		return [
			['soft_ids','filter','filter'=>static fn ($ids)=>is_array($ids)
				? array_values(array_unique($ids, SORT_REGULAR)) : []],
			[['soft_ids','tag_id','format','conditions'],'required'],
			['soft_ids','each','rule'=>['integer','min'=>1]],
			['soft_ids','exist','targetClass'=>Soft::class,'targetAttribute'=>'id','allowArray'=>true],
			['tag_id','integer'],
			['tag_id','exist','targetClass'=>Tags::class,'targetAttribute'=>'id','filter'=>['archived'=>0]],
			['format','in','range'=>array_keys(Yii::$app->params['soft.version_formats']),'strict'=>true],
			['conditions','validateConditions'],
		];
	}

	/** Заполняет правило допустимыми значениями при генерации демоданных. */
	public function afterGenerate(GenerationContext $context, array $options = []): void
	{
		parent::afterGenerate($context, $options);
		$overrides = $options['overrides'] ?? [];
		$formats = Yii::$app->params['soft.version_formats'];
		if (!array_key_exists('format', $overrides)) $this->format = array_key_first($formats);
		if (!array_key_exists('conditions', $overrides)) {
			// Имена полей зависят от выбранного формата, поэтому случайная строка не подходит.
			$field = array_key_first($formats[$this->format]['fields'] ?? []);
			$value = match ($formats[$this->format]['fields'][$field][1] ?? '') {
				'semver'=>'1.0.0', 'numeric'=>'1.0', default=>'1',
			};
			$this->conditions = $field === null ? '{}' : json_encode([$field=>['op'=>'=', 'value'=>$value]], JSON_THROW_ON_ERROR);
		}
		if (!array_key_exists('soft_ids', $overrides)) {
			$softId = Soft::find()->select('id')->orderBy('id')->scalar()
				?: ModelFactory::create(Soft::class, ['seed'=>$context->seed])?->id;
			$this->soft_ids = $softId ? [$softId] : [];
		}
		if (!array_key_exists('tag_id', $overrides)) {
			$this->tag_id = Tags::find()->select('id')->where(['archived'=>0])->orderBy('id')->scalar()
				?: ModelFactory::create(Tags::class, ['seed'=>$context->seed, 'overrides'=>['archived'=>0]])?->id;
		}
	}

	/** Тег для вывода на вкладке обнаружений. */
	public function getTag()
	{
		return $this->hasOne(Tags::class, ['id'=>'tag_id']);
	}

	/** Возвращает продукты, к установкам которых применяется правило. */
	public function getSoft(): ActiveQuery
	{
		return $this->hasMany(Soft::class, ['id'=>'soft_id'])
			->viaTable(self::PRODUCTS_TABLE, ['rule_id'=>'id']);
	}

	/** Собирает теги по продуктам и версиям из сохранённых обнаружений одной ОС. */
	public static function forComputer(Comps $comp): array
	{
		$hits = (new Query())->from('soft_hits')->select(['soft_id','hits'])
			->where(['comp_id'=>$comp->id])->andWhere(['not', ['hits'=>null]])
			->indexBy('soft_id')->all();
		if (!$hits) return [];

		// Одно правило может относиться к нескольким установленным продуктам.
		$links = (new Query())->from(self::PRODUCTS_TABLE)->where(['soft_id'=>array_keys($hits)])->all();
		if (!$links) return [];
		$rules = self::find()->where(['id'=>array_column($links, 'rule_id')])->with('tag')->indexBy('id')->all();
		$byProduct = [];
		foreach ($links as $link) {
			if (isset($rules[$link['rule_id']])) $byProduct[$link['soft_id']][] = $rules[$link['rule_id']];
		}
		$result = [];
		foreach ($byProduct as $softId=>$productRules) {
			$packages = json_decode($hits[$softId]['hits'], true)['packages'] ?? [];
			$tags = self::matchingTags($productRules, $packages, $comp->os ?? '', $versions);
			foreach ($tags as $tag) {
				foreach ($versions[$tag->id] as $version) $result[$softId][$version][] = $tag;
			}
		}
		return $result;
	}

	/** Выбирает уникальные пары тегов и продуктов через правила. */
	public static function tagProductsQuery(): Query
	{
		return (new Query())->from(['products'=>self::PRODUCTS_TABLE])
			->innerJoin(['rule'=>static::tableName()], 'rule.id = products.rule_id')
			->select(['rule.tag_id','products.soft_id'])->distinct();
	}

	/** Удаляет правила через модель, чтобы каждое удаление попало в журнал. */
	public static function deleteForTag(int $tagId): void
	{
		foreach (static::findAll(['tag_id'=>$tagId]) as $rule) {
			if (!$rule->delete()) throw new \RuntimeException('Не удалось удалить правило тега.');
		}
	}

	/** Ограничивает выборку правил привязками к указанному продукту. */
	public static function findForSoft(int $softId): ActiveQuery
	{
		return static::find()->where(['id'=>(new Query())->select('rule_id')
			->from(self::PRODUCTS_TABLE)->where(['soft_id'=>$softId])]);
	}

	/** Возвращает название формата, сохраняя код удалённого формата. */
	public function getFormatLabel(): string
	{
		return Yii::$app->params['soft.version_formats'][$this->format]['label'] ?? $this->format;
	}

	/** Формирует текст условий или ошибку ранее сохранённого правила. */
	public function conditionLabels(): array
	{
		if ($error = $this->conditionError()) return [$error];

		$fields = SoftwareVersionFilter::HOST_FIELDS + Yii::$app->params['soft.version_formats'][$this->format]['fields'];
		$labels = [];
		foreach ($this->getConditionsArray() as $field=>$condition) {
			if (trim($condition['value']) !== '') {
				[$label, $type] = $fields[$field];
				$value = SoftwareVersionFilter::bound($type, $condition['value']);
				if ($condition['op'] === 'range') {
					$labels[] = $value.($condition['lowerOp'] === '>' ? ' < ' : ' ≤ ').$label
						.' '.SoftwareVersionFilter::OPERATORS[$condition['upperOp']].' '.SoftwareVersionFilter::bound($type, $condition['end']);
				} else {
					$labels[] = $label.' '.SoftwareVersionFilter::WORDS[$condition['op']].' '.$value;
				}
			}
		}
		return $labels;
	}

	/** Декодирует условия, сохраняя различие между пустым набором и ошибкой. */
	public function getConditionsArray(): ?array
	{
		$data = json_decode($this->conditions ?? '', true);
		return is_array($data) ? $data : null;
	}

	/** Возвращает ошибку в том числе для правил, чей формат изменился после записи. */
	public function conditionError(): ?string
	{
		$format = is_string($this->format) ? (Yii::$app->params['soft.version_formats'][$this->format] ?? null) : null;
		if (!$format) return 'Выберите доступный формат версии.';
		$data = $this->getConditionsArray();
		return $data === null ? 'Некорректные условия.' : SoftwareVersionFilter::error($format, $data);
	}

	/** Сообщает об ошибке формы при сохранении правила. */
	public function validateConditions()
	{
		if ($error = $this->conditionError()) $this->addError('conditions', $error);
	}

	/** Проверяет все условия на одной версии, пропуская устаревшие правила. */
	public function matches(string $version, string $os=''): bool
	{
		return !$this->conditionError() && SoftwareVersionFilter::matches(
			$version, Yii::$app->params['soft.version_formats'][$this->format], $this->getConditionsArray(), $os
		);
	}
}
