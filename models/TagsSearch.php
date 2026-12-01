<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * TagsSearch представляет модель для поиска тегов
 */
class TagsSearch extends Tags
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'usage_count'], 'integer'],
            [['name', 'slug', 'color', 'description', 'created_at', 'updated_at', 'updated_by'], 'safe'],
            [['archived', 'inheritable'], 'boolean'],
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
     * Создает data provider для модели Tags с примененными фильтрами
     *
     * @param array $params Параметры поиска
     *
     * @return ActiveDataProvider
     */
    public function search($params)
    {
        $query = Tags::find();

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'sort' => [
                'defaultOrder' => [
                    'usage_count' => SORT_DESC,
                    'name' => SORT_ASC,
                ],
            ],
            'pagination' => [
                'pageSize' => 50,
            ],
        ]);

        $this->load($params);

        if (!$this->validate()) {
            return $dataProvider;
        }

        // Фильтрация по точным значениям
        $query->andFilterWhere([
            'id' => $this->id,
            'usage_count' => $this->usage_count,
            'archived' => $this->archived,
            'inheritable' => $this->inheritable,
        ]);

        // Фильтрация по частичному совпадению
        $query->andFilterWhere(['like', 'name', $this->name])
            ->andFilterWhere(['like', 'slug', $this->slug])
            ->andFilterWhere(['like', 'color', $this->color])
            ->andFilterWhere(['like', 'description', $this->description])
            ->andFilterWhere(['like', 'updated_by', $this->updated_by]);

        // Обычная дата по-прежнему задаёт нижнюю границу.
        foreach (['created_at', 'updated_at'] as $column) {
            $value = $this->$column;
            if (!empty($value)) {
                $query->andFilterWhere(QueryHelper::valuePresenceCondition($column, $value)
                    ?? ['>=', $column, $value]);
            }
        }

        return $dataProvider;
    }
}
