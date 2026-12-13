<?php

namespace app\modules\schedules\models;

use app\helpers\QueryHelper;
use yii\data\ActiveDataProvider;
use app\helpers\StringHelper;

/**
 * SchedulesEntriesSearch represents the model behind the search form of `\app\modules\schedules\models\SchedulesEntries`.
 */
class SchedulesEntriesSearch extends SchedulesEntries
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'schedule_id'], 'integer'],
            [['date', 'schedule', 'comment', 'created_at'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function scenarios()
    {
        // bypass scenarios() implementation in the parent class
        return [];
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
        $query = SchedulesEntries::find()->where(['or',
			['not',['in', 'schedules_entries.date', ['1','2','3','4','5','6','7','def']]],
			['schedules_entries.date'=>null]
		]);

        // add conditions that should always apply here

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
			'sort' => [
				'defaultOrder' => [
					'date' => SORT_DESC
				]
			]
        ]);

        $this->load($params);
        
        // grid filtering conditions
        $query->andFilterWhere([
            'schedules_entries.id' => $this->id,
            'schedules_entries.schedule_id' => $this->schedule_id,
        ]);

        $query->andFilterWhere(['or',
				['like', 'schedules_entries.date', $this->date],
				['like', 'schedules_entries.date_end', $this->date]
			])
            ->andFilterWhere(QueryHelper::querySearchString('schedules_entries.schedule',$this->schedule))
            ->andFilterWhere(QueryHelper::querySearchString('schedules_entries.comment',$this->comment));

        return $dataProvider;
    }
	
	/*public function beforeValidate()
	{
		//корректируем сценарии перед валидацией
		$this->scenario=self::SCENARIO_DEFAULT;
	}*/
}
