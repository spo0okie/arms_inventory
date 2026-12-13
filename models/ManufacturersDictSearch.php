<?php

namespace app\models;

use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use app\models\ManufacturersDict;

/**
 * ManufacturersDictSearch represents the model behind the search form of `app\models\ManufacturersDict`.
 */
class ManufacturersDictSearch extends ManufacturersDict
{
    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['id', 'manufacturers_id'], 'integer'],
            [['word'], 'safe'],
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
     * Creates data provider instance with search query applied
     *
     * @param array $params
     *
     * @return ActiveDataProvider
     */
    public function search($params)
    {
        $query = ManufacturersDict::find();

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
            'manufacturers_dict.id' => $this->id,
            'manufacturers_dict.manufacturers_id' => $this->manufacturers_id,
        ]);

        $query->andFilterWhere(['or like', 'manufacturers_dict.word', \app\helpers\StringHelper::explode($this->word,'|',true,true)]);

        return $dataProvider;
    }
}
