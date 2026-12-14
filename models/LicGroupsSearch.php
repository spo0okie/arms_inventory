<?php

namespace app\models;

use app\helpers\StringHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * LicGroupsSearch represents the model behind the search form of `app\models\LicGroups`.
 */
class LicGroupsSearch extends LicGroups
{
	/** Скалярный фильтр по продукту. У основной модели soft_ids загружает состав группы. */
	public $soft_ids;

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['id', 'soft_ids'], 'integer'],
            [['descr', 'comment', 'created_at'], 'safe'],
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

	/** Возвращает по одной строке на группу независимо от количества совместимых продуктов. */
	public function search($params): ActiveDataProvider
	{
		$query=LicGroups::find()->with('soft');
		$provider=new ActiveDataProvider(['query'=>$query]);
		// У групп с одинаковым описанием сохраняем порядок на границе страниц.
		$sort=$provider->getSort();
		$sort->defaultOrder=['descr'=>SORT_ASC];
		$sort->attributes['descr']=[
			'asc'=>['lic_groups.descr'=>SORT_ASC,'lic_groups.id'=>SORT_ASC],
			'desc'=>['lic_groups.descr'=>SORT_DESC,'lic_groups.id'=>SORT_ASC],
		];

		$this->load($params);
		if (!$this->validate()) return $provider;

		$query->andFilterWhere(['or like','lic_groups.descr',StringHelper::explode($this->descr,'|',true,true)])
			->andFilterWhere(['or like','lic_groups.comment',StringHelper::explode($this->comment,'|',true,true)]);

		// В карточке ПО фильтруем группы по продукту, для показа сохраняем полный состав группы.
		$groups=LicGroups::find()->select('lic_groups.id')->andFilterWhere(['soft.id'=>$this->soft_ids]);
		if ($groups->where) $query->andWhere(['in','lic_groups.id',$groups->joinWith('soft',false)]);
		return $provider;
	}
}
