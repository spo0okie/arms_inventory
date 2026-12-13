<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/** Фильтры списка категорий материалов. */
class MaterialsTypesSearch extends MaterialsTypes
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'scans_id'], 'integer'],
            [['code', 'name', 'units', 'comment', 'updated_at', 'updated_by'], 'safe'],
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

	/** Отбирает категории и загружает материалы для расчёта количества и остатка. */
	public function search($params): ActiveDataProvider
	{
		$query=MaterialsTypes::find()->with(['materials.usages','materials.children']);
		$dataProvider=new ActiveDataProvider([
			'query'=>$query,
			'sort'=>['defaultOrder'=>['name'=>SORT_ASC]],
		]);

		$this->load($params);
		if (!$this->validate()) return $dataProvider;

		// Все фильтры относятся к категории. У материалов и расходов есть свои поля comment.
		foreach (['code','name','units','comment'] as $field) {
			$query->andFilterWhere(QueryHelper::querySearchString($this->getAttributeFilter($field),$this->$field));
		}
		return $dataProvider;
	}
}
