<?php

namespace app\models;

use app\helpers\MacsHelper;
use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\ActiveQuery;

/**
 * TechsSearch represents the model behind the search form of `app\models\Techs`.
 */
class TechsSearch extends Techs
{
	
	/** Связи, совпадающие у отбора и сортировки. Остальные зависят от операции. */
	private const FILTER_AND_SORT_RELATIONS=[
		'user'=>'user','user_position'=>'user','user_dep'=>'user.orgStruct',
		'departments_id'=>'department','partners_id'=>'partner',
		'comp_id'=>'comp','ip'=>'comp','mac'=>'comp',
	];

	public $ids;
	public $model;
	public $user;
	public $place;
	public $type_id;
	public $inv_sn;
	public $user_position;
	public $user_dep;
	public $comp_hw;
	public $comp_updated_at;
	public $is_computer;
	//переключатель показа оборудования в архивных состояниях (см. showArchived в списках)
	public $archived;

	
	/**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
			[['ids','state_id'],'each','rule'=>['integer']],
			[['is_computer','archived'],'boolean'],
            [[
				'type_id',
				'model_id',
				'places_id',

			], 'integer'],
            [[
				'num',
				'hostname',

				'inv_num',
				'inv_sn',
				'sn',
				'uid',
	
				'user',
				'user_dep',
				'user_position',
				'departments_id',
	
				'comp_id',
				'comp_hw',
				'comp_updated_at',

				'partners_id',
				
				'ip',
				'mac',

				'model',
				'place',

				'comment',
				'history',	//записная книжка оборудования (issue #206)

			], 'safe'],
			['mac', 'filter', 'filter' => function ($value) {
				return MacsHelper::fixList($value);
			}]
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
     * Creates data provider instance with search query applied
     *
     * @param array $params
     *
     * @return ActiveDataProvider
     */
    public function search($params)
    {
		// Зависимости ячеек загружаем только для оборудования на выбранной странице.
		$query=Techs::find()->with([
			'place','comp.netIps.network','comps','netIps.network.segment.marker',
			'user.orgStruct','model.manufacturer','model.type','state.marker',
			'partner','department','contracts','services',
		]);
		$this->load($params);
	
		//строка полной маркировки такая сложная, т.к. надо проверить что каждая компонента не NULL
		//т.к. CONCAT в который передали хоть один NULL верент ответом также NULL
		$mark='CONCAT(IFNULL(techs.sn,""), ", ", IFNULL(techs.inv_num,""), ", " , IFNULL(techs.uid,""))';
		$num='UCASE(CONCAT(IFNULL(techs.hostname,""), IFNULL(techs.num,"")))';

		$sort=[
			'defaultOrder'=>['num'=>SORT_ASC],
			'attributes'=>QueryHelper::stableSortAttributes([
				'num'=>$num,
				'inv_num'=>'techs.inv_num',
				'sn'=>'techs.sn',
				'hostname'=>'techs.hostname',
				'uid'=>'techs.uid',
				'inv_sn'=>$mark,
				'user'=>'users.Ename',
				'user_position'=>'users.doljnost',
				'user_dep'=>'org_struct.name',
				'departments_id'=>'departments.name',
				'partners_id'=>'CONCAT(partners.uname,partners.bname)',
				'state_id'=>'tech_states.name',
				// Как и в ячейке «ОС», используем только основную ОС из techs.comp_id.
				'comp_id'=>'comps.name',
				'ip'=>'concat(comps.ip,techs.ip)',
				'mac'=>'concat(comps.mac,techs.mac)',
				'model'=>'tech_models.name',
				'place'=>'getplacepath(techs.places_id)',
				'comment'=>'techs.comment',
			],'techs.id'),
		];

		if ($this->validate()) $this->applyFilters($query,$num,$mark);
		$total=(clone $query)->count('distinct(techs.id)');
		// Несколько IP одной ОС могут совпасть с фильтром. Оборудование занимает одну строку.
		$provider=new ActiveDataProvider([
			'query'=>$query->groupBy('techs.id'),
			'totalCount'=>$total,
			'pagination'=>['pageSize'=>100],
			'sort'=>$sort,
		]);
		QueryHelper::joinForSort($provider,self::FILTER_AND_SORT_RELATIONS+[
			'state_id'=>'state','model'=>'model',
		]);
		return $provider;
	}

	/** Подключаем только связи активных условий. Основная ОС comp и список всех ОС comps различаются. */
	private function applyFilters(ActiveQuery $query,string $num,string $mark): void
	{
		QueryHelper::joinForFilter($query,$this,self::FILTER_AND_SORT_RELATIONS+[
			'place'=>'place','comp_hw'=>'comp','comp_updated_at'=>'comp',
			'model'=>'model.manufacturer','type_id'=>'model','is_computer'=>'model.type',
		]);
		// Скрытые через ip_ignore адреса в сырой строке comps.ip не участвуют.
		if (strlen((string)$this->ip)) {
			$query->leftJoin('ips_in_comps comp_ips_link','comp_ips_link.comps_id = comps.id')
				->leftJoin('net_ips comp_ips','comp_ips.id = comp_ips_link.ips_id');
		}
		
		
		//по умолчанию не показываем оборудование в архивных состояниях
		//(tech_states.archived=1). Показать их можно переключателем "Архивные"
		//(URL-параметр showArchived -> $this->archived), выбором конкретного
		//статуса, либо запросом явного списка id (напр. связанное с сервисом
		//оборудование — там пользователь ждёт все выбранные записи).
		//NULL (оборудование без состояния) остаётся видимым за счёт LEFT JOIN.
		if (!$this->archived && empty($this->state_id) && empty($this->ids)) {
			$query->joinWith(['state'],false)->andWhere(['or',
				['tech_states.archived'=>0],
				['tech_states.archived'=>null],
			]);
		}

        $query
			->andFilterWhere(['techs.id'=>$this->ids])
			->andFilterWhere(QueryHelper::querySearchString($num, $this->num))
			->andFilterWhere(QueryHelper::querySearchString('techs.hostname', $this->hostname))

			->andFilterWhere(QueryHelper::querySearchString('techs.inv_num', $this->inv_num))
			->andFilterWhere(QueryHelper::querySearchString('techs.sn', $this->sn))
			->andFilterWhere(QueryHelper::querySearchString('techs.uid', $this->uid))
			//поиск по инв-номеру ищет также и по записной книжке оборудования (issue #206)
			->andFilterWhere(QueryHelper::querySearchString(['AND/OR',$mark,'IFNULL(techs.history,"")'], $this->inv_sn))

			->andFilterWhere(QueryHelper::querySearchString('users.Ename', $this->user))
			->andFilterWhere(QueryHelper::querySearchString('users.Doljnost', $this->user_position))
			->andFilterWhere(QueryHelper::querySearchString('org_struct.name',$this->user_dep))
			->andFilterWhere(QueryHelper::querySearchString('departments.name',$this->departments_id))
	
			->andFilterWhere(QueryHelper::querySearchString('comps.name', $this->comp_id))
			->andFilterWhere(QueryHelper::querySearchString('comps.raw_hw',$this->comp_hw))
			->andFilterWhere(QueryHelper::querySearchNumberOrDate('comps.updated_at',$this->comp_updated_at))
	
	
			->andFilterWhere(QueryHelper::querySearchString('concat(manufacturers.name," ",tech_models.name)',$this->model))
			->andFilterWhere(QueryHelper::querySearchString('getplacepath(places.id)', $this->place))
			
			->andFilterWhere(QueryHelper::querySearchString('CONCAT(partners.uname,partners.bname)', $this->partners_id))

            ->andFilterWhere(QueryHelper::querySearchString(['OR','comp_ips.text_addr','techs.ip'], $this->ip))

			->andFilterWhere(['techs.model_id'=>$this->model_id])
			->andFilterWhere(['techs.state_id'=>$this->state_id])
			->andFilterWhere(['techs.places_id'=>$this->places_id])
			->andFilterWhere(['tech_models.type_id'=>$this->type_id])
			->andFilterWhere(['tech_types.is_computer'=>$this->is_computer])

			->andFilterWhere(QueryHelper::querySearchString('techs.comment', $this->comment))
			//отдельный фильтр по записной книжке оборудования (issue #206)
			->andFilterWhere(QueryHelper::querySearchString('techs.history', $this->history));

		//поиск MAC: обычный LIKE (частичный/точный) ИЛИ вхождение в сохранённый
		//диапазон MAC (issue #120). Ищем и по MAC оборудования, и по MAC его ОС.
		if (strlen((string)$this->mac)) {
			$macLike=QueryHelper::querySearchString(['OR','comps.mac','techs.mac'], $this->mac);
			$macRange=MacsHelper::rangeMemberCondition(['comps.mac','techs.mac'], $this->mac);
			$query->andWhere($macRange ? ['or',$macLike,$macRange] : $macLike);
		}
	}
}
