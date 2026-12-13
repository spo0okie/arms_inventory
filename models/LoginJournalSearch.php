<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use app\models\LoginJournal;
use app\helpers\StringHelper;

/**
 * LoginJournalSearch represents the model behind the search form of `app\models\LoginJournal`.
 */
class LoginJournalSearch extends LoginJournal
{
	/** значение фильтра по типу окончания, означающее «сессия открыта» */
	const FILTER_OPEN=0;

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['type', 'end_type'], 'integer'],
            [['time', 'calc_time', 'end_time', 'comp_name', 'user_login', 'users_id', 'comps_id'], 'safe'],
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
        $query = LoginJournal::find()
        ->joinWith('user')
        ->joinWith('comp.arm');

        // add conditions that should always apply here

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
	        'sort'=> ['defaultOrder' => ['calc_time'=>SORT_DESC,'id'=>SORT_DESC]],
		    'pagination' => ['pageSize' => 100,],
        ]);

        $this->load($params);

        if (!$this->validate()) {
            // uncomment the following line if you do not want to return any records when validation fails
            // $query->where('0=1');
            return $dataProvider;
        }

		$query->andFilterWhere(['login_journal.type'=>$this->type]);
		foreach (['time','calc_time','end_time'] as $field) {
			$query->andFilterWhere(QueryHelper::querySearchNumberOrDate($this->getAttributeFilter($field),$this->$field));
		}
		//тип окончания; особое значение фильтра — «открыта»: сессия службы без окончания
		if ((string)$this->end_type === (string)static::FILTER_OPEN) {
			$query->andWhere(['not',['login_journal.session_uid'=>null]])
				->andWhere(['login_journal.end_time'=>null]);
		} else {
			$query->andFilterWhere(['login_journal.end_type'=>$this->end_type]);
		}
		$query->andFilterWhere(QueryHelper::querySearchString('login_journal.comp_name',$this->comp_name));
		$query->andFilterWhere(QueryHelper::querySearchString('login_journal.user_login',$this->user_login));
		$query->andFilterWhere(QueryHelper::querySearchString('users.Ename',$this->users_id));
		$query->andFilterWhere(QueryHelper::querySearchString('comps.name',$this->comps_id));
		
        return $dataProvider;
    }
}
