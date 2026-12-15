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

        // У списка режим задан контроллером. В отдельном поиске остаётся точный фильтр формы.
        $grid = $this->archived !== null;
        if ($grid) QueryHelper::filterArchived($query, $this->archived);
        QueryHelper::loadGridFilters($this, $params);

        if (!$this->validate()) {
            return $dataProvider;
        }

        // Фильтрация по точным значениям
        $query->andFilterWhere([
            'tags.id' => $this->id,
            'tags.usage_count' => $this->usage_count,
            'tags.archived' => $grid ? null : $this->archived,
            'tags.inheritable' => $this->inheritable,
        ]);

        // Фильтрация по частичному совпадению
        foreach (['name','slug','color','description','updated_by'] as $field) {
            $query->andFilterWhere(['like',$this->getAttributeFilter($field),$this->$field]);
        }

        // Обычная дата по-прежнему задаёт нижнюю границу.
        foreach (['created_at', 'updated_at'] as $field) {
            $column = $this->getAttributeFilter($field);
            $value = $this->$field;
            if (!empty($value)) {
                $query->andFilterWhere(QueryHelper::valuePresenceCondition($column, $value)
                    ?? ['>=', $column, $value]);
            }
        }

        return $dataProvider;
    }
}
