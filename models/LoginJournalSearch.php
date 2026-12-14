<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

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

	/** Поиск по событиям журнала и текущим именам сотрудника и ОС. */
	public function search($params): ActiveDataProvider
	{
		// АРМ нужен ячейке. Поиск по исходным значениям события обходится без связей.
		$query=LoginJournal::find()->with(['user','comp.arm']);
		// Сохраняем все ключи сортировки Yii, включая исходные значения полей события.
		$columns=[];
		foreach ($this->attributes() as $name) $columns[$name]='login_journal.'.$name;
		$dataProvider=new ActiveDataProvider([
			'query'=>$query,
			'sort'=>[
				'defaultOrder'=>['calc_time'=>SORT_DESC,'id'=>SORT_DESC],
				'attributes'=>QueryHelper::stableSortAttributes($columns,'login_journal.id'),
			],
			'pagination'=>['pageSize'=>100],
		]);

		$this->load($params);
		if (!$this->validate()) return $dataProvider;

		QueryHelper::joinForFilter($query,$this,['users_id'=>'user','comps_id'=>'comp']);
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
