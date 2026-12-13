<?php

namespace app\models;

use app\helpers\QueryHelper;
use app\helpers\PhoneHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * UsersSearch represents the model behind the search form of `app\models\Users`.
 */
class UsersSearch extends Users
{
	public $org_name;
	public $orgStruct_name;
	public $shortName;
	public $archived=true;
    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['Persg', 'Uvolen', 'nosync','org_id'], 'integer'],
            [['shortName', 'Doljnost', 'Ename', 'Login', 'Email', 'Phone', 'Mobile', 'work_phone',  'employee_id', 'orgStruct_name','org_name','Orgeh'], 'safe'],
        ];
    }

    /**
     * @inheritdoc
     */
    public function scenarios()
    {
        // bypass scenarios() implementation in the parent class
        return Model::scenarios();
    }

    /**
     * Поиск сотрудников с отдельными параметрами навигации для таблицы во вкладке.
     *
     * @param array $params
     * @param array|null $columns Видимые поля для загрузки связей.
     * @param string|null $providerId Идентификатор таблицы во вкладке.
     *
     * @return ActiveDataProvider
     */
	public function search($params,$columns=null,?string $providerId=null)
	{
		
		[$query,$filter]=(new Users())->prepareSearch($columns);
		
		$sort=[
			//'defaultOrder' => ['num'=>'E'],
			'attributes'=>[
				'employee_id',
				'Ename',
				'shortName'=>[
					'asc'=>['users.Ename'=>SORT_ASC],
					'desc'=>['users.Ename'=>SORT_DESC],
				],
				'Doljnost',
				'orgStruct_name'=>[
					'asc'=>['org_struct.name'=>SORT_ASC],
					'desc'=>['org_struct.name'=>SORT_DESC],
				],
				'org_name'=>[
					'asc'=>['partners.bname'=>SORT_ASC],
					'desc'=>['partners.bname'=>SORT_DESC],
				],
				'Login',
				'Email',
				'Phone',
				'Mobile'=>[
					'asc'=>['concat(users.Phone,users.private_phone)'=>SORT_ASC],
					'desc'=>['concat(users.Phone,users.private_phone)'=>SORT_DESC],
				],
			]
		];
		
        // add conditions that should always apply here

        $dataProvider = new ActiveDataProvider([
            'id' => $providerId,
            'query' => $query,
        ]);

        $this->load($params);

        if (!$this->validate()) {
            // uncomment the following line if you do not want to return any records when validation fails
            // $query->where('0=1');
            return $dataProvider;
        }
        
        if (!$this->archived) {
			$filter
				->andWhere(static::notResignedCondition());
		}
		
		// Скрытие колонки не должно убирать связь, по которой продолжается поиск из URL.
		$orgRelations=['org_name'=>'org','orgStruct_name'=>'orgStruct'];
		foreach ($orgRelations+['Phone'=>'techs'] as $field=>$relation) {
			if (strlen((string)$this->$field)) $filter->joinWith([$relation],false);
		}
		$filter
			->andFilterWhere(['users.Orgeh'=>$this->Orgeh])
			->andFilterWhere(['users.org_id'=>$this->org_id])
			->andFilterWhere(QueryHelper::querySearchString('users.employee_id',$this->employee_id))
			->andFilterWhere(QueryHelper::querySearchString('users.Doljnost',$this->Doljnost))
			->andFilterWhere(QueryHelper::querySearchString('users.Ename',$this->Ename))
			->andFilterWhere(QueryHelper::querySearchString('users.Ename',$this->shortName))
			->andFilterWhere(QueryHelper::querySearchString('users.Login',$this->Login))
			->andFilterWhere(QueryHelper::querySearchString('users.Email',$this->Email))
			->andFilterWhere(QueryHelper::querySearchString(['OR','users.Phone','techs.comment'], $this->Phone))
			->andFilterWhere(PhoneHelper::searchCondition(['users.Mobile','users.private_phone'], $this->Mobile))
			->andFilterWhere(QueryHelper::querySearchString('partners.bname',$this->org_name))
			->andFilterWhere(QueryHelper::querySearchString('org_struct.name',$this->orgStruct_name));
		
		if ($filter->where) {
			//фильтруем запрос данных по ID из фильтра, который мы только что получили при помощи разных WHERE
			$query->where(static::tableName().'.id in ('.$filter->createCommand()->rawSql.')');
		}
		
		// Yii выбирает имя параметра сортировки по id в момент установки sort.
		$totalQuery=clone $query;
		$dataProvider=new ActiveDataProvider([
			'id'=>$providerId,
			'query'=>$query->groupBy('users.id'),
			'totalCount'=>$totalQuery->count('distinct(users.id)'),
			'sort'=>$sort,
		]);
		QueryHelper::joinForSort($dataProvider,$orgRelations);
		return $dataProvider;
    }
}
