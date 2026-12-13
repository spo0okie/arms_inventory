<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * ContractsSearch represents the model behind the search form of `app\models\Contracts`.
 */
class ContractsSearch extends Contracts
{
	
	/**
	 * @var mixed|null
	 */
    public $fullname;
    public $partners;
    public $users;

	/**
	 * @var mixed|null
	 */
	public $total;
	
	public $deliveryStatus;

	/** @var bool[] Именованные аргументы getSname() для текущей раскладки таблицы. */
	public array $nameOptions=[];
	
	public function rules()
    {
        return [
            [['id', 'state_id'], 'integer'],
            [['fullname', 'comment','total','deliveryStatus','name','partners','users','date','pay_id'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function scenarios()
    {
        // bypass scenarios() implementation in the parent class
        return Model::scenarios();
    }
	
	/**
	 * Формирует поиск по документам и параметры составного имени для колонки.
	 *
	 * @param array $params
	 *
	 * @param string[]|null $columns Видимые поля списка.
	 * @return ActiveDataProvider
	 */
    public function search($params,$columns=null)
    {
        $query = Contracts::find()->with([
			'currency',
			'partners',
	        'techs',
	        'licItems',
	        'services',
			'successor',
			'children',
			'users',
			//.marker — жадная загрузка цветового маркера состояния (issue #141)
	        'state.marker',
        ]);
	
		// В составное имя входят реквизиты, для которых нет отдельной видимой колонки.
		$visible=array_flip($columns??Contracts::$defaultColumns);
		$this->nameOptions=[
			'date'=>!isset($visible['date']),
			'payId'=>!isset($visible['pay_id']),
			'partner'=>!isset($visible['partners']),
			'user'=>!isset($visible['users']),
		];
		$this->load($params);

		// В сортировке участвуют только поля документа. Связи подключаются в подзапросе отбора.
		$partnersExpression="ifnull(`partners`.`uname`,'".static::$noPartnerSuffix."'),' (', ifnull(`partners`.`bname`,'') , ')'";
		$parts=$this->nameOptions;
		// В подписи дата может быть интервалом. Комментарий доступен для поиска при любой раскладке.
		$prefix=($parts['date']?"concat_ws(' - ',ifnull(contracts.date,'нет даты'),contracts.end_date),' - ',":'')
			.($parts['payId']?"ifnull(contracts.pay_id,''),":'')
			."contracts.name,' - ',";
		$comment="ifnull(contracts.comment,'')";
		$nameSort="concat($prefix$comment)";
		// getPartnersNames() подставляет сотрудника только при отсутствии контрагента.
		$participant='';
		if ($parts['partner']) {
			$person=$parts['user']?'users.Ename':"''";
			$participant="case when partners.id is not null then concat($partnersExpression) "
				."when users.id is not null then $person else '".static::$noPartnerSuffix."' end,";
		}
		$nameExpression="concat($prefix$participant$comment)";

		$sort=[
			'attributes'=>[
				'date',
				'name'=>[
					'asc'=>[$nameSort=>SORT_ASC],
					'desc'=>[$nameSort=>SORT_DESC],
				],
				'pay_id',
				'total',
				'charge',
				'updated_at'
			],
			'defaultOrder'=>[
				'date'=>SORT_DESC
			]
		];
	
	
		// Отбор по участникам не меняет число строк одного документа.
		$joinSubQuery=Contracts::find()
			->select('DISTINCT(contracts.id)')
			->joinWith(['partners','users'],false);
	
		$joinSubQuery->andFilterWhere(QueryHelper::querySearchString($nameExpression,$this->name));
		$joinSubQuery->andFilterWhere(QueryHelper::querySearchString("CONCAT($partnersExpression)",$this->partners));
		$joinSubQuery->andFilterWhere(QueryHelper::querySearchString('users.Ename',$this->users));

		$query
			->andFilterWhere(['contracts.state_id'=>$this->state_id])
			->andFilterWhere(QueryHelper::querySearchNumberOrDate('contracts.date',$this->date,[QueryHelper::class,'likeToken']))
			->andFilterWhere(QueryHelper::querySearchNumberOrDate('contracts.total',$this->total))
			->andFilterWhere(QueryHelper::querySearchString('contracts.pay_id',$this->pay_id));
	    
	    if (strlen($this->deliveryStatus??'')) {
			$delivery='ifnull(contracts.techs_delivery,0) + ifnull(contracts.materials_delivery,0) + ifnull(contracts.lics_delivery,0)';
			$query->andWhere($delivery.($this->deliveryStatus ? '>0' : '=0'));
		}
	    
		// Сохраняем условия основного запроса и добавляем отбор по участникам договора.
		if ($joinSubQuery->where) $query->andWhere(['in','contracts.id',$joinSubQuery]);

	    return new ActiveDataProvider([
		    'query' => $query,
			'sort' => $sort
	    ]);
    }
}
