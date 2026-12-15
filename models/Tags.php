<?php

namespace app\models;

use app\helpers\StringHelper;
use app\models\base\ArmsModel;
use Yii;
use yii\db\Query;
use yii\helpers\Inflector;

/**
 * Модель для работы с тегами
 *
 * @property int $id
 * @property string $name Название тега
 * @property string $slug Уникальный идентификатор
 * @property string $color Цвет фона в HEX формате
 * @property string $description Описание назначения тега
 * @property string|null $links Ссылки на связанные ресурсы, по одной на строку
 * @property int $usage_count Количество использований
 * @property bool $archived Признак архивирования
 * @property bool $inheritable Признак наследования дочерними объектами
 * @property string|null $status_set Набор статусов установки ПО
 * @property string $created_at Дата создания
 * @property string $updated_at Дата последнего изменения
 * @property string $updated_by Автор последних изменений
 *
 * @property string $textColor Вычисленный цвет текста для контрастности
 */
class Tags extends ArmsModel
{
	/** Расположение элементов в табличных списках этой модели. */
	public static string $listWrapMode='wrap';

	/** Собирает обнаруженные продукты и подходящие версии по ОС для вкладки «ПО». */
	public function taggedInstallations(?int $compId=null, ?int $softId=null, array $excludeProcessed=[]): array
	{
		if ($this->archived) return [];
		$hits = SoftHits::taggedQuery()->select(['h.comp_id','h.soft_id','h.version'])
			->andWhere(['l.tag_id'=>$this->id])->andFilterWhere(['h.comp_id'=>$compId,'h.soft_id'=>$softId])
			->orderBy(['h.soft_id'=>SORT_ASC,'h.comp_id'=>SORT_ASC,'h.id'=>SORT_ASC])->all();
		$products = Soft::find()->where(['id'=>array_unique(array_column($hits,'soft_id'))])
			->with('manufacturer')->indexBy('id')->all();
		$result = [];
		foreach ($hits as $hit) {
			$id = $hit['comp_id'];
			$product = $hit['soft_id'];
			$version = $hit['version'];
			$decision = $excludeProcessed[$this->id][$id][$product][$version] ?? null;
			if ($decision && SoftTagDecision::STATUSES[$decision->status]['processed']) continue;
			$result[$id][$product]['name'] = $products[$product]->name;
			$result[$id][$product]['versions'][$version] = $version;
		}
		return $result;
	}

	/** При восстановлении актуализируем назначения, включая удалённые за время архивации правила. */
	public function afterSave($insert, $changedAttributes)
	{
		parent::afterSave($insert, $changedAttributes);
		if (!$insert && !$this->archived && !empty($changedAttributes['archived'])) {
			$old = SoftHits::taggedQuery()->select('h.soft_id')->andWhere(['l.tag_id'=>$this->id])->distinct()->column();
			$products = $this->getSoft()->select('soft.id')->column();
			SoftHits::retag(['h.soft_id'=>array_unique(array_merge($old,$products))]);
		}
	}

	/** Удаляет правила версий, ссылавшиеся на удалённый тег. */
	public function afterDelete()
	{
		links\TagsLinks::deleteAll(['tag_id'=>$this->id,'model_class'=>SoftHits::class]);
		SoftVersionTagRule::deleteForTag($this->id);
		parent::afterDelete();
	}

    /** @var string Название модели в единственном числе */
    public static $title = 'Тег';
    
    /** @var string Название модели во множественном числе */
    public static $titles = 'Теги';

	public static function modelDescription(): string
	{
		return 'Теги для маркировки объектов: название, цвет, счётчик использований.';
	}
    
    /** @var string Атрибут, который считается именем модели */
    public static $nameAttr = 'name';
    
	/** Сохраняет тег и изменения связанных правил вместе с журналами. */
	public function transactions()
	{
		return [self::SCENARIO_DEFAULT=>self::OP_ALL];
	}
    
    /**
     * Схема связей модели согласно AttributeLinksModelTrait
     * @var array
     */
    public $linksSchema = [
        'services_ids' => [Services::class, 'tags_ids', 'updater' => [
            'viaTableCondition' => ['model_class' => Services::class],
            'viaTableAttributesValue' => ['model_class' => Services::class],
        ]],
        'orgStructs_ids' => [OrgStruct::class, 'tags_ids', 'loader' => 'orgStructs', 'updater' => [
            'viaTableCondition' => ['model_class' => OrgStruct::class],
            'viaTableAttributesValue' => ['model_class' => OrgStruct::class],
        ]],
    ];
    
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'tags';
    }

    /** Возвращает названия тегов по ID в алфавитном порядке для Select2. */
    public static function fetchNames(bool $activeOnly = false): array
    {
        $query = static::find()->select(['name', 'id'])->orderBy(['name'=>SORT_ASC, 'id'=>SORT_ASC]);
        // При назначении нового тега список ограничен действующими тегами.
        if ($activeOnly) $query->where(['archived'=>0]);
        return $query->indexBy('id')->column();
    }
    
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['name', 'color'], 'required'],
			['status_set','default','value'=>null],
			['status_set','in','range'=>array_keys(SoftTagDecision::SETS)],
            [['name'], 'string', 'max' => 32],
            [['name'], 'trim'],
            [['slug'], 'string', 'max' => 48],
            [['slug'], 'unique'],
            [['color'], 'string', 'max' => 7],
            [['color'], 'match', 'pattern' => '/^#[0-9A-Fa-f]{6}$/', 'message' => 'Цвет должен быть в формате HEX (#RRGGBB)'],
            [['description'], 'string', 'max' => 255],
            // Формат ввода и вывод ссылок задаёт общий тип атрибута links.
            [['links'], 'string'],
            [['usage_count'], 'integer'],
            [['usage_count'], 'default', 'value' => 0],
            [['archived', 'inheritable'], 'boolean'],
            [['archived', 'inheritable'], 'default', 'value' => 0],
            [['created_at', 'updated_at'], 'safe'],
            [['updated_by'], 'string', 'max' => 32],
            [['services_ids'], 'each', 'rule' => ['integer']],
        ];
    }
    
    /**
     * Метаданные атрибутов согласно AttributeDataModelTrait
     * {@inheritdoc}
     */
    public function attributeData()
    {
        return array_merge(parent::attributeData(), [
			'status_set'=>['Набор статусов', 'typeClass'=>\app\types\ChoiceType::class,
				'fieldList'=>SoftTagDecision::SETS, 'placeholder'=>'Без статусов',
				'hint'=>'Обработка установок ПО, подходящих под правила этого тега.'],
            'name' => [
                'label' => 'Название',
                'hint' => 'Название тега (до 32 символов)',
                'indexLabel' => 'Тег',
                'type' => 'string',
                'typeClass' => \app\types\StringType::class,
            ],
            'slug' => [
                'label' => 'Slug',
                'hint' => 'Уникальный идентификатор (генерируется автоматически из названия)',
                'type' => 'string',
                'readOnly' => true,
                'typeClass' => \app\types\StringType::class,
            ],
            'color' => [
                'label' => 'Цвет',
                'hint' => 'Цвет фона тега в формате HEX (#RRGGBB). Цвет текста подбирается автоматически для обеспечения контрастности.',
                'indexLabel' => 'Цвет',
                'type' => 'string',
                'typeClass' => \app\types\ColorType::class,
            ],
            'description' => [
                'label' => 'Описание',
                'hint' => 'Краткое описание назначения тега (до 255 символов)',
                'type' => 'text',
                'typeClass' => \app\types\TextType::class,
            ],
            'usage_count' => [
                'label' => 'Использований',
                'hint' => 'Количество объектов с этим тегом (обновляется автоматически)',
                'indexLabel' => 'Исп.',
                'type' => 'integer',
                'readOnly' => true,
                'typeClass' => \app\types\IntegerType::class,
            ],
            'inheritable' => [
                'label' => 'Наследуемый',
                'hint' => 'Тег передаётся дочерним сервисам и подразделениям на всех уровнях вложенности.',
                'typeClass' => \app\types\BooleanType::class,
            ],
            'services_ids' => [
                'label' => 'Сервисы',
                'hint' => 'Сервисы, помеченные этим тегом',
                'indexLabel' => 'Сервисы',
                'placeholder' => 'Нет связанных сервисов',
                'typeClass' => \app\types\LinkType::class,
            ],
			'updated_by' => [
				'Обновил',
				'hint' => 'Кто последним изменил запись (заполняется автоматически)',
			],
        ]);
    }
    
    /**
     * Генерация slug перед сохранением
     * {@inheritdoc}
     */
    public function beforeSave($insert)
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }
        
        // Генерируем slug если его нет
        if (empty($this->slug)) {
            $this->slug = $this->generateSlug($this->name);
        }
        
        return true;
    }
    
    /**
     * Генерирует уникальный slug из названия
     * 
     * @param string $name Название тега
     * @return string Уникальный slug
     */
    protected function generateSlug($name)
    {
        // Транслитерация и преобразование в slug
        $slug = Inflector::slug($name, '-', true);
        
        // Если slug пустой (например, только спецсимволы), используем fallback
        if (empty($slug)) {
            $slug = 'tag-' . time();
        }
        
        // Проверяем уникальность и добавляем суффикс при коллизиях
        $originalSlug = $slug;
        $counter = 2;
        
        while ($this->slugExists($slug)) {
            $slug = $originalSlug . '-' . $counter;
            $counter++;
        }
        
        return $slug;
    }
    
    /**
     * Проверяет существование slug в БД
     * 
     * @param string $slug Проверяемый slug
     * @return bool
     */
    protected function slugExists($slug)
    {
        $query = static::find()->where(['slug' => $slug]);
        
        // Исключаем текущую запись при обновлении
        if (!$this->isNewRecord) {
            $query->andWhere(['!=', 'id', $this->id]);
        }
        
        return $query->exists();
    }
    
    /**
     * Вычисляет контрастный цвет текста (#000 или #fff) на основе яркости фона
     * Использует алгоритм WCAG для обеспечения читаемости
     * 
     * @return string '#000000' или '#ffffff'
     */
    public function getTextColor()
    {
        return \app\helpers\ColorHelper::contrastColor($this->color);
    }
    
    /**
     * Пересчитывает количество использований тега
     * 
     * @return bool
     */
    public function recalculateUsageCount()
    {
        $this->usage_count = (int) Yii::$app->db->createCommand(
            'SELECT COUNT(*) FROM tags_links WHERE tag_id = :tag_id',
            [':tag_id' => $this->id]
        )->queryScalar();
        
        return $this->silentSave(false);
    }
    
    /**
     * Связь с сервисами через junction table
     * @return \yii\db\ActiveQuery
     */
    public function getServices()
    {
        return $this->hasMany(Services::class, ['id' => 'model_id'])
            ->viaTable('tags_links', ['tag_id' => 'id'], function($query) {
                $query->andWhere(['model_class' => Services::class]);
            });
    }

    /** Возвращает подразделения, которым назначен этот тег. */
    public function getOrgStructs(): \yii\db\ActiveQuery
    {
        return $this->hasMany(OrgStruct::class, ['id' => 'model_id'])
            ->viaTable('tags_links', ['tag_id' => 'id'], function ($query) {
                $query->andWhere(['model_class' => OrgStruct::class]);
            });
    }

    /** Возвращает правила тегирования версий, которые назначают этот тег. */
    public function getVersionRules(): \yii\db\ActiveQuery
    {
        return $this->hasMany(SoftVersionTagRule::class, ['tag_id'=>'id']);
    }

    /** Возвращает ПО, в правилах тегирования версий которого используется этот тег. */
    public function getSoft(): \yii\db\ActiveQuery
    {
        return $this->hasMany(Soft::class, ['id' => 'soft_id'])
            ->viaTable(SoftVersionTagRule::PRODUCTS_TABLE, ['tag_id' => 'id'],
                static fn ($query) => $query->from(['tag_products'=>SoftVersionTagRule::tagProductsQuery()]));
    }
 
}
