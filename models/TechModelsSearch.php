<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * TechModelsSearch represents the model behind the search form of `app\models\TechModels`.
 */
class TechModelsSearch extends TechModels
{

	public $type;

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'type_id'], 'integer'],
            [['name', 'comment', 'type'], 'safe'],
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
		// Тип задаёт первый ключ сортировки. Маркер нужен только для вывода.
		$query=TechModels::find()->with(['type.marker','manufacturer']);

        QueryHelper::filterArchived($query,$this->archived);

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
	        'pagination' => ['pageSize' => 100,],
        ]);

		// Сортировка по имени заменяет направление внутри типа по тому же ключу orderBy().
		$dataProvider->getSort()->attributes['name']=[
			'asc'=>['tech_models.name'=>SORT_ASC],
			'desc'=>['tech_models.name'=>SORT_DESC],
		];

        $this->load($params);

		if (!$this->validate()) return $dataProvider;


		$query->joinWith('type',false);
		QueryHelper::joinForFilter($query,$this,['name'=>'manufacturer']);
        $query->andFilterWhere(['or like', 'concat(`manufacturers`.`name`," ",`tech_models`.`name`)', \app\helpers\StringHelper::explode($this->name,'|',true,true)])
	        ->andFilterWhere(['or like', '`tech_types`.`name`', \app\helpers\StringHelper::explode($this->type,'|',true,true)])
            ->andFilterWhere(['or like', 'tech_models.comment', \app\helpers\StringHelper::explode($this->comment,'|',true,true)]);

        $query->orderBy([
	        '`tech_types`.`name`'=>SORT_ASC,
	        'tech_models.name'=>SORT_ASC,
        ]);
        
        return $dataProvider;
    }
}
