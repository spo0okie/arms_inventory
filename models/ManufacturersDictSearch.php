<?php

namespace app\models;

use app\helpers\StringHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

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

	/** Поиск вариантов написания с загрузкой производителей видимой страницы. */
	public function search($params,$columns=null): ActiveDataProvider
	{
		// Для фильтра по ID достаточно самой записи словаря, имя нужно только видимой колонке.
		$query=ManufacturersDict::find()->with($this->attributesJoins($columns));
		$provider=new ActiveDataProvider(['query'=>$query]);
		$this->load($params);
		if (!$this->validate()) return $provider;

		$query->andFilterWhere([
			'manufacturers_dict.id'=>$this->id,
			'manufacturers_dict.manufacturers_id'=>$this->manufacturers_id,
		])->andFilterWhere(['or like','manufacturers_dict.word',StringHelper::explode($this->word,'|',true,true)]);
		return $provider;
	}
}
