<?php

namespace app\models;

use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * MarkersSearch — модель поиска/фильтрации маркеров
 */
class MarkersSearch extends Markers
{
	/**
	 * {@inheritdoc}
	 */
	public function rules()
	{
		return [
			[['id'], 'integer'],
			[['name', 'color', 'text_color', 'border_color', 'border_style', 'comment'], 'safe'],
			[['archived'], 'boolean'],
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
	 * Создает data provider для модели Markers с примененными фильтрами
	 *
	 * @param array $params Параметры поиска
	 * @param array|null $columns Отображаемые колонки (не используется)
	 * @return ActiveDataProvider
	 */
	public function search($params, $columns = null)
	{
		$query = Markers::find();

		$dataProvider = new ActiveDataProvider([
			'query' => $query,
			'sort' => [
				'defaultOrder' => ['name' => SORT_ASC],
			],
			'pagination' => [
				'pageSize' => 50,
			],
		]);

		$this->load($params);

		if (!$this->validate()) {
			return $dataProvider;
		}

		$query->andFilterWhere([
			'markers.id' => $this->id,
			'markers.archived' => $this->archived,
			'markers.border_style' => $this->border_style,
		]);

		foreach (['name','color','text_color','border_color','comment'] as $field) {
			$query->andFilterWhere(['like',$this->getAttributeFilter($field),$this->$field]);
		}

		return $dataProvider;
	}
}
