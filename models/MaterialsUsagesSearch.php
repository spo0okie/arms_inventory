<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use app\helpers\StringHelper;

/**
 * MaterialsUsagesSearch represents the model behind the search form of `app\models\MaterialsUsages`.
 */
class MaterialsUsagesSearch extends MaterialsUsages
{

	public $sname;
	public $place;
	public $material;
	public $to;
	
	
	private static $placeCode='getplacepath(materials.places_id)';
	private static $materialCode='CONCAT(materials_types.name, ":", materials.model)';
	// Сортировка и фильтр получателя используют номер оборудования и комментарий расхода.
	private static $toCode='CONCAT(ifnull(techs.num,""), " ",materials_usages.comment)';

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'materials_id', 'techs_id'], 'integer'],
            [['date', 'comment','to','place','material'], 'safe'],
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
     * @param string[]|null $columns Видимые поля списка.
     *
     * @return ActiveDataProvider
     */
	public function search($params,$columns=null): ActiveDataProvider
	{
		// Состав строки определяет раскладка. Фильтры и порядок работают и при скрытой колонке.
		$query=MaterialsUsages::find()->with($this->attributesJoins($columns));
		$relations=['place'=>'material','material'=>'material.type','to'=>'tech'];
		$dataProvider=new ActiveDataProvider([
			'query'=>$query,
			'pagination'=>['pageSize'=>100],
			'sort'=>[
				'defaultOrder'=>['date'=>SORT_DESC],
				'attributes'=>QueryHelper::stableSortAttributes([
					'place'=>static::$placeCode,
					'material'=>static::$materialCode,
					'to'=>static::$toCode,
					'date'=>'materials_usages.date',
					'count'=>'materials_usages.count',
				],'materials_usages.id'),
			],
		]);
		QueryHelper::joinForSort($dataProvider,$relations);

		$this->load($params);
		if (!$this->validate()) return $dataProvider;
		QueryHelper::joinForFilter($query,$this,$relations);
		$query->andFilterWhere([
			'materials_usages.id'=>$this->id,
			'materials_usages.materials_id'=>$this->materials_id,
			'materials_usages.techs_id'=>$this->techs_id,
		]);
		// getplacepath принимает ID места партии. Отдельное соединение с places не требуется.
		$query->andFilterWhere(['or like',static::$placeCode,StringHelper::explode($this->place,'|',true,true)])
			->andFilterWhere(['or like',static::$materialCode,StringHelper::explode($this->material,'|',true,true)])
			->andFilterWhere(['or like',static::$toCode,StringHelper::explode($this->to,'|',true,true)])
			->andFilterWhere(QueryHelper::querySearchNumberOrDate('materials_usages.date',$this->date,
				static fn($token,$column) => ['like',$column,trim($token)]));

		return $dataProvider;
	}
}
