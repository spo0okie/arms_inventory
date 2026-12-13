<?php

namespace app\models;

use app\helpers\QueryHelper;
use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use app\models\LicItems;

/**
 * LicItemsSearch represents the model behind the search form of `app\models\LicItems`.
 */
class LicItemsSearch extends LicItems
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'lic_group_id', 'count'], 'integer'],
            [['descr', 'comment', 'active_from', 'active_to', 'created_at'], 'safe'],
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
        $query = LicItems::find();

        // add conditions that should always apply here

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
            'lic_items.id' => $this->id,
            'lic_items.lic_group_id' => $this->lic_group_id,
            'lic_items.count' => $this->count,
        ]);

        // Для обычной даты сохраняем точное совпадение.
        foreach (['active_from', 'active_to', 'created_at'] as $field) {
            $column = $this->getAttributeFilter($field);
            $value = $this->$field;
            $query->andFilterWhere(QueryHelper::valuePresenceCondition($column, $value) ?? [$column => $value]);
        }

        foreach (['descr','comment'] as $field) {
            $query->andFilterWhere(['or like',$this->getAttributeFilter($field),\app\helpers\StringHelper::explode($this->$field,'|',true,true)]);
        }

        return $dataProvider;
    }
}
