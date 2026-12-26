<?php

namespace app\models;

use app\generation\context\GenerationContext;
use app\models\base\ArmsModel;
use app\models\traits\MaterialUsagesModelCalcFieldsTrait;

/**
 * This is the model class for table "materials_usages".
 *
 * @property int $id id
 * @property int $materials_id Материал
 * @property int $count Количество
 * @property string $date Дата расхода
 * @property int       $arms_id АРМ
 * @property int       $techs_id Оборудование
 * @property string    $comment Коментарий
 * @property string    $sname Поисковая строка
 * @property string    $to Куда потрачено
 * @property float     $cost Стоимость пачки материалов
 * @property float     $charge НДС
 *
 * @property Currency  $currency Валюта покупки
 * @property Materials $material
 * @property Techs     $tech
 */
class MaterialsUsages extends ArmsModel
{
	use MaterialUsagesModelCalcFieldsTrait;

	/** @var int|string|null Положительное количество для формы изъятия ЗИП. */
	public $returnCount;

	/** Фабрика создаёт расход. Для возврата тест должен явно указать количество и исходную установку. */
	public function afterGenerate(GenerationContext $context, array $options = []): void
	{
		parent::afterGenerate($context, $options);
		if (!array_key_exists('returnCount', $options['overrides'] ?? [])) $this->returnCount = null;
	}

	/** При изъятии возвращаем материал в исходную партию отрицательным расходом. */
	public function beforeValidate(): bool
	{
		// AJAX-проверка и сохранение должны одинаково трактовать знак.
		if ($this->returnCount !== null) {
			$this->count = is_numeric($this->returnCount) ? -(int)$this->returnCount : null;
		}
		return parent::beforeValidate();
	}
	
	/** Проверяет доступное количество по партии и оборудованию без редактируемой строки. */
	public function validateReturnCount(): void
	{
		if ($this->hasErrors('materials_id') || $this->hasErrors('techs_id')) return;

		// В сумму уже входят предыдущие изъятия со знаком минус.
		$query=self::find()->where(['materials_id'=>$this->materials_id, 'techs_id'=>$this->techs_id]);
		if (!$this->isNewRecord) $query->andWhere(['<>','id',$this->id]);
		$available=max(0,(int)$query->sum('count'));
		if ($this->returnCount > $available) {
			$this->addError('returnCount', "Можно изъять не более $available.");
		}
	}

	public static $title='Расход материалов';
	public static $titles='Расход материалов';
	/** Расход создают из карточки материала, у которого есть остаток. */
	public static $indexCreateFrom=[
		'model'=>Materials::class,
		'hint'=>'Откройте карточку материала с ненулевым остатком и нажмите «Использовать».',
	];

	public static function modelDescription(): string
	{
		return 'Использование материалов: списания из партий ЗИП/материалов с указанием кто, когда и на что.';
	}
	public static $helptitle="ЗиП и Материалы:расход";
	public static $nameAttr='to';


	/**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'materials_usages';
    }
	
	public $linksSchema=[
		'techs_id'=>[Techs::class,'materials_usages_ids'],
		'materials_id'=>[Materials::class,'usages_ids'],
	];
    
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['materials_id', 'count', 'date', 'comment'], 'required'],
			[['materials_id', 'count', 'techs_id'], 'integer'],
			[['returnCount', 'techs_id'], 'required', 'when'=>fn()=> $this->returnCount !== null],
			['returnCount', 'integer', 'min'=>1],
			['returnCount', 'validateReturnCount'],
            [['date','history'], 'safe'],
            [['comment','history'], 'string'],
            [['materials_id'], 'exist', 'skipOnError' => true, 'targetClass' => Materials::className(), 'targetAttribute' => ['materials_id' => 'id']],
            [['techs_id'], 'exist', 'skipOnError' => true, 'targetClass' => Techs::className(), 'targetAttribute' => ['techs_id' => 'id']],
        ];
    }

	/**
	 * {@inheritdoc}
	 */
	public function attributeData()
	{
		return [
			'materials_id' => [
				'Материал',
				'join'=>'material.type',
				'hint' => 'Что использовано для работы',
				'placeholder' => 'Выберите расходуемый материал',
			],
			'material' => ['alias'=>'materials_id',],
			'returnCount' => [
				'Количество',
				'hint'=>'Сколько единиц изъять из оборудования и вернуть в выбранную партию',
			],
			'count' => [
				'Количество',
				// После числа выводится единица измерения типа материала.
				'join'=>'material.type',
				'indexLabel'=>'Кол-во',
				'hint' => 'Сколько израсходовано в ед. изм. материала',
			],
			'date' => [
				'Дата расхода',
				'hint' => 'Дата проведения работ связанных с расходом',
			],
			'techs_id' => [
				'Оборудование',
				'hint' => 'Оборудование на которое был потрачен материал или установлен ЗиП',
				'placeholder' => 'Выберите оборудование назначения'
			],
			'comment' => [
				'Пояснение',
				'hint' => 'Что за работы производились<br>'.
					'(коротко, для просмотра в списке)',
			],
			'history' => [
				'Подробно',
				'hint' => 'Подробности по списанию. Кто инициатор, номер заявки, какие-то нюансы',
				'type' => 'text',
				'typeClass' => \app\types\TextType::class,
			],
			'sname' => ['Описание', 'typeClass' => \app\types\StringType::class],
			'place' => ['Откуда', 'typeClass' => \app\types\StringType::class, 'join'=>'material.place'],
			'to' => ['Куда', 'typeClass' => \app\types\StringType::class, 'join'=>'tech'],
			'cost' => ['Стоимость', 'typeClass' => \app\types\FloatType::class, 'join'=>['material.currency']],
			'charge' => ['в т.ч. НДС', 'typeClass' => \app\types\FloatType::class, 'join'=>['material.currency']],
		];
	}

	/**
     * @return \yii\db\ActiveQuery
     */
    public function getMaterial()
    {
        return $this->hasOne(Materials::className(), ['id' => 'materials_id']);
    }

	/**
	 * @return \yii\db\ActiveQuery
	 */
	public function getTech()
	{
		return $this->hasOne(Techs::className(), ['id' => 'techs_id']);
	}
	
}
