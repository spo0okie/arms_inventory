<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * ServicesSearch represents the model behind the search form of `app\models\Services`.
 */
class ServicesSearch extends Services
{
	public $ids;
	public $sites;
	public $comps;
	public $techs;
	public $tags;
	public $compsAndTechs;
	public $maintenanceReqs;
	public $maintenanceJobs;
	public $segment;
	public $responsible;
	public $responsible_ids;
	public $supportSchedule;
	public $providingSchedule;
	public $directlySupported; //поддержка объявлена явно для этого сервиса

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
	        [['is_end_user', 'responsible_id', 'providing_schedule_id', 'support_schedule_id'], 'integer'],
			[['responsible_ids'], 'each', 'rule'=>['integer']],
			['id','validateIntegerOrArrayOfInteger'],
            [[
            	'name',
				'description',
				'segment',
				'sites',
				'responsible',
				'providingSchedule',
				'supportSchedule',
				'directlySupported',
				'comps',
				'techs',
				'compsAndTechs',
				'maintenanceJobs',
				'maintenanceReqs',
				'weight',
				'tags',
				'updated_at'
			], 'safe'],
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

	/** Выбирает сервисы для списка и дерева. Связи для вывода готовят видимые колонки. */
	public function search($params)
	{
		$query=Services::find();
		// Границы вкладки и положение переключателей действуют и при ошибке ввода.
		if ($this->ids!==null) $query->andWhere(['in','services.id',$this->ids]);
		if (!$this->parent_id) $query->andWhere(['services.parent_id'=>null]);
		if (!$this->archived) $query->andWhere(['services.archived'=>0]);

		$provider=new ActiveDataProvider([
			'query'=>$query,
			'pagination'=>false,
			'sort'=>['defaultOrder'=>['name'=>SORT_ASC,'id'=>SORT_ASC]],
		]);
		$this->load($params);
		if (!$this->validate()) return $provider;

		if ($this->segment!==null && $this->segment!=='') {
			// Фильтр сегмента учитывает значение, унаследованное от родителя.
			$query->leftJoin('segments','segments.id=getServiceSegment(services.id)')
				->andFilterWhere(QueryHelper::querySearchString('segments.name',$this->segment));
		}
		foreach (['providingSchedule'=>'providing_schedule.name','supportSchedule'=>'support_schedule.name'] as $field=>$column) {
			if ($this->$field===null || $this->$field==='') continue;
			$query->joinWith($field,false)->andFilterWhere(QueryHelper::querySearchString($column,$this->$field));
		}

		$query->andFilterWhere([
			'services.segment_id' => $this->segment_id,
			'services.is_end_user' => $this->is_end_user,
			'services.responsible_id' => $this->responsible_id,
			'services.providing_schedule_id' => $this->providing_schedule_id,
			'services.support_schedule_id' => $this->support_schedule_id,
		]);
		$query
			->andFilterWhere(['or',
				QueryHelper::querySearchString('services.name', $this->name),
				QueryHelper::querySearchString('services.search_text',$this->name),
				QueryHelper::querySearchString( 'services.description', $this->name),
			])
			->andFilterWhere(QueryHelper::querySearchNumberOrDate('services.weight', $this->weight))
			->andFilterWhere(QueryHelper::querySearchNumberOrDate('services.updated_at',$this->updated_at))
			->andFilterWhere(QueryHelper::querySearchString('services.notebook',$this->notebook));

		// Условия одной коллекции проверяем вместе. Несколько совпадений дают один сервис в выдаче и COUNT.
		$matches=Services::find()->select('services.id');
		$filters=[
			'comps'=>'comps.name',
			'techs'=>['AND/OR','techs.num','techs.hostname'],
			'compsAndTechs'=>['AND/OR','comps.name','techs.num','techs.hostname'],
			'tags'=>'tags.name',
			'responsible'=>['or','responsible.Ename','support.Ename','infrastructure_responsible.Ename','infrastructure_support.Ename'],
		];
		foreach ($filters as $field=>$columns) {
			if ($this->$field===null || $this->$field==='') continue;
			$matches->joinWith($this->getAttributeJoins($field) ?: [$field],false)
				->andFilterWhere(QueryHelper::querySearchString($columns,$this->$field));
		}
		if ($this->sites!==null && $this->sites!=='') {
			$matches->joinWith(['armPlaces','techPlaces'],false)->andFilterWhere(['or',
				QueryHelper::querySearchString('getplacepath(places_in_svc_arms.id)',$this->sites),
				QueryHelper::querySearchString('getplacepath(places_in_svc_techs.id)',$this->sites),
			]);
		}
		if ($this->directlySupported) {
			$matches->joinWith('support',false)->andWhere(['or',
				['not',['services.responsible_id'=>null]],
				['not',['users_in_services.id'=>null]],
			]);
		}
		if (is_array($this->responsible_ids)) {
			$matches->joinWith(['responsible','support'],false)->andWhere(['or',
				['responsible.id'=>$this->responsible_ids],
				['support.id'=>$this->responsible_ids],
			]);
		}
		if ($matches->where) $query->andWhere(['in','services.id',$matches]);
		return $provider;
	}
}
