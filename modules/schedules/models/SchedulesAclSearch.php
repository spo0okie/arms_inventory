<?php

namespace app\modules\schedules\models;

use app\helpers\QueryHelper;
use app\models\Acls;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use app\helpers\StringHelper;

/**
 * SchedulesSearch represents the model behind the search form of `\app\modules\schedules\models\Schedules`.
 */
class SchedulesAclSearch extends Schedules
{
	
	public $objects;
	public $resources;
	public $aclPartners;
	public $accessTypes;
	public $acePartners;
	public $aceDepartments;
	
	public $archived;
	
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id'], 'integer'],
			['archived','boolean'],
            [['name','objects','resources','aclPartners','accessTypes','acePartners','aceDepartments'], 'safe'],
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
    public function search($params,$columns=null)
    {
		// Условия одной записи должны совпасть в одном ACL. Несколько совпадений дают одно расписание.
		$filter=Acls::find()->select('acls.schedules_id')->where(['not',['acls.schedules_id'=>null]]);
		$query=Schedules::find()->where(['schedules.override_id'=>null,'schedules.id'=>$filter]);
		QueryHelper::loadGridFilters($this,$params);
		if (!$this->archived) $query->andWhere(Schedules::activeCondition());
		
		$dataProvider = new ActiveDataProvider([
			'query' => $query,
			'sort'=> ['defaultOrder' => ['id'=>SORT_DESC]]
		]);
		
        if (!$this->validate()) {
			return $dataProvider;
        }
	
		$query->andFilterWhere(['or like', 'CONCAT(IFNULL(schedules.name,""),IFNULL(schedules.description,""),IFNULL(schedules.history,""))', StringHelper::explode($this->name,'|',true,true)]);

		QueryHelper::joinForFilter($filter,$this,[
			'acePartners'=>'aces.users.org','aceDepartments'=>'aces.users.orgStruct',
			'accessTypes'=>'aces.accessTypes','objects'=>['aces.comps','aces.users'],
			'resources'=>['comp','service','tech','ip'],
		]);
		
		$filter->andFilterWhere(['or like', 'CONCAT(partners.bname," ",partners.uname)', StringHelper::explode($this->acePartners,'|',true,true)]);
		
		$filter->andFilterWhere(['or like', 'org_struct.name', StringHelper::explode($this->aceDepartments,'|',true,true)]);
		
		$filter->andFilterWhere(['or like', 'access_types.name', StringHelper::explode($this->accessTypes,'|',true,true)]);
		
		$filter->andFilterWhere(['or',
			['or like', 'comps_subjects.name', StringHelper::explode($this->objects,'|',true,true)],
			['or like', 'users_subjects.Ename', StringHelper::explode($this->objects,'|',true,true)],
			['or like', 'aces.ips', StringHelper::explode($this->objects,'|',true,true)],
			['or like', 'aces.comment', StringHelper::explode($this->objects,'|',true,true)],
		]);
		
		$filter->andFilterWhere(['or',
			['or like', 'comps_resources.name', StringHelper::explode($this->resources,'|',true,true)],
			['or like', 'services_resources.name', StringHelper::explode($this->resources,'|',true,true)],
			['or like', 'techs_resources.num', StringHelper::explode($this->resources,'|',true,true)],
			['or like', 'ips_resources.text_addr', StringHelper::explode($this->resources,'|',true,true)],
			['or like', 'acls.comment', StringHelper::explode($this->resources,'|',true,true)],
		]);
		
		return $dataProvider;
    }
}
