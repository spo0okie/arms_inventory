<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\data\ArrayDataProvider;
use app\helpers\StringHelper;

/**
 * MaterialsSearch represents the model behind the search form of `app\models\Materials`.
 */
class MaterialsSearch extends Materials
{
	private static $modelSearch='concat( materials_types.name , ": ", materials.model )';
	public $rest;
	public $place;
	public $type;
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'parent_id', 'rest', 'type_id', 'places_id'], 'integer'],
            [['date', 'model', 'it_staff_id', 'comment', 'history','place','type'], 'safe'],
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
		// Только тип участвует в поиске и сортировке. Связи для строки и getUsed() читаем на страницу.
		$query=Materials::find()->joinWith('type')->with(['itStaff','place','children','usages']);
		$sort=[
			'defaultOrder' => ['type'=>SORT_ASC],
			'attributes'=>[
				'place'=>[
					'asc'=>['getplacepath(materials.places_id)'=>SORT_ASC],
					'desc'=>['getplacepath(materials.places_id)'=>SORT_DESC],
				],
				'type'=>[
					'asc'=>['materials_types.name'=>SORT_ASC],
					'desc'=>['materials_types.name'=>SORT_DESC],
				],
				'model'=>[
					'asc'=>[static::$modelSearch=>SORT_ASC],
					'desc'=>[static::$modelSearch=>SORT_DESC],
				],
				'comment'=>[
					'asc'=>['materials.comment'=>SORT_ASC],
					'desc'=>['materials.comment'=>SORT_DESC],
				],
				'date'=>[
					'asc'=>['materials.date'=>SORT_ASC],
					'desc'=>['materials.date'=>SORT_DESC],
				],
			]
		];

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
	        'pagination' => [
		        'pageSize'=>100
	        ],
			'sort'=>$sort
        ]);

        $this->load($params);

	    if (is_null($this->rest)||!strlen($this->rest)) $this->rest=1;
	    
        if (!$this->validate()) {
            // uncomment the following line if you do not want to return any records when validation fails
            // $query->where('0=1');
            return $dataProvider;
        }

		// Суммируем до соединения, иначе каждое перемещение повторится для каждого расхода.
		$moved=Materials::find()
			->select(['materials.parent_id','total'=>'SUM(materials.count)'])
			->groupBy('materials.parent_id');
		$used=MaterialsUsages::find()
			->select(['materials_usages.materials_id','total'=>'SUM(materials_usages.count)'])
			->groupBy('materials_usages.materials_id');
		$query->leftJoin(['moved'=>$moved],'moved.parent_id=materials.id')
			->leftJoin(['used'=>$used],'used.materials_id=materials.id')
			->andWhere(['>=','(materials.count - IFNULL(moved.total,0) - IFNULL(used.total,0))',$this->rest]);

        $query->andFilterWhere([
            'materials.id' => $this->id,
            'materials.parent_id' => $this->parent_id,
            'materials.type_id' => $this->type_id,
            'materials.places_id' => $this->places_id,
        ]);
		
        $query->andFilterWhere(['or like', static::$modelSearch, StringHelper::explode($this->model,'|',true,true)])
			->andFilterWhere(['or like', 'getplacepath(materials.places_id)', StringHelper::explode($this->place,'|',true,true)])
			->andFilterWhere(['or like', 'materials.comment', StringHelper::explode($this->comment,'|',true,true)])
			->andFilterWhere(QueryHelper::querySearchNumberOrDate('materials.date',$this->date,
				static fn($token,$column) => ['like',$column,trim($token)]));

        return $dataProvider;
    }
	
	/**
	 * @param $groups array
	 * @param $model Materials
	 */
	public function pushToTypesGroup(&$groups,$model)
	{
		foreach ($groups as $key=>$group) {
			if (
				$group['place_id']==$model->places_id
				&&
				$group['type_id']==$model->type_id
			) {
				$groups[$key]['models'][]=$model;
				return;
			}
		}
		
		$groups[]=[
			'place_id'=>$model->places_id,
			'type_id'=>$model->type_id,
			'place'=>$model->place->fullName,
			'type'=>$model->type->name,
			'model'=>$model->type->name,
			'models'=>[$model]
		];
	}
	
	/**
	 * @param $groups array
	 * @param $model Materials
	 */
	public function pushToNamesGroup(&$groups,$model)
	{
		foreach ($groups as $key=>$group) {
			if (
				$group['place_id']==$model->places_id
				&&
				$group['name']==$model->model
			) {
				$groups[$key]['models'][]=$model;
				return;
			}
		}
		
		$groups[]=[
			'place_id'=>$model->places_id,
			'type_id'=>$model->type_id,
			'name'=>$model->model,
			'place'=>$model->place->fullName,
			'type'=>$model->type->name,
			'model'=>$model->type->name.':'.$model->model,
			'models'=>[$model]
		];
	}
	
	/**
	 * Creates data provider instance with search query applied
	 *
	 * @param array $params
	 *
	 * @return ArrayDataProvider
	 */
	public function searchTypeGroups($params)
	{
		$data=$this->search($params);
		$groups=[];
		foreach ($data->models as $model)
			$this->pushToTypesGroup($groups,$model);
		
		return new ArrayDataProvider([
			'allModels'=>$groups,
			'pagination'=>false,
			'sort' => [
				'attributes' => ['place', 'model'],
				'defaultOrder' => ['place'=>SORT_ASC,'model'=>SORT_ASC],
			],
		]);
	}

	/**
	 * Creates data provider instance with search query applied
	 *
	 * @param array $params
	 *
	 * @return ArrayDataProvider
	 */
	public function searchNameGroups($params)
	{
		return $this->groupByName($this->search($params));
	}

	/** Собирает группы из подготовленной выборки общего каталога или карточки категории. */
	public function groupByName(ActiveDataProvider $data): ArrayDataProvider
	{
		$groups=[];
		foreach ($data->models as $model)
			$this->pushToNamesGroup($groups,$model);
		
		return new ArrayDataProvider([
			'allModels'=>$groups,
			'pagination'=>false,
			'sort' => [
				'attributes' => ['place', 'model'],
				'defaultOrder' => ['place'=>SORT_ASC,'model'=>SORT_ASC],
			],
		]);
	}
}
