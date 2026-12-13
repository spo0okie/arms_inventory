<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * SandboxesSearch represents the model behind the search form of `app\models\Sandboxes`.
 */
class SandboxesSearch extends Sandboxes
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'network_accessible'], 'integer'],
            [['name', 'suffix', 'notepad', 'links', 'updated_at', 'updated_by'], 'safe'],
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
        $query = Sandboxes::find();

        QueryHelper::filterArchived($query,$this->archived);

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
        ]);

        $this->load($params);

        if (!$this->validate()) {
            // uncomment the following line if you do not want to return any records when validation fails
            // $query->where('0=1');
            return $dataProvider;
        }

        // grid filtering conditions
        $query->andFilterWhere([
            'sandboxes.id' => $this->id,
            'sandboxes.network_accessible' => $this->network_accessible,
        ]);
        $query->andFilterWhere(QueryHelper::valuePresenceCondition('sandboxes.updated_at', $this->updated_at)
            ?? ['sandboxes.updated_at' => $this->updated_at]);

        foreach (['name','suffix','notepad','links','updated_by'] as $field) {
            $query->andFilterWhere(['like',$this->getAttributeFilter($field),$this->$field]);
        }

        return $dataProvider;
    }
}
