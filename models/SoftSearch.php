<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\Query;
use app\helpers\StringHelper;

/**
 * SoftSearch represents the model behind the search form of `\app\models\Soft`.
 */
class SoftSearch extends Soft
{
	public $soft_lists_ids;
	/** В карточках список ПО включает компоненты. В каталоге есть отдельный переключатель. */
	public bool $showComponents=true;

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['id', 'manufacturers_id','soft_lists_ids'], 'integer'],
            [['descr', 'comment', 'items'], 'safe'],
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
    public function search(array $params)
    {
		// Подписи нужен производитель. Счётчики получают количества через loaderCount().
		$query=Soft::find()->with('manufacturer');
		QueryHelper::filterArchived($query,$this->archived);
		if (!$this->showComponents) {
			$link=(new Query())->from('soft_components')->where('soft_components.component_id = soft.id');
			$query->andWhere(['not exists',$link]);
		}
		$dataProvider=new ActiveDataProvider([
			'query'=>$query,
			'sort'=>[
				'defaultOrder'=>['descr'=>SORT_ASC],
				'attributes'=>QueryHelper::stableSortAttributes([
					'descr'=>'CONCAT(manufacturers.name,soft.descr)',
					'manufacturers_id'=>'manufacturers.name',
					'comment'=>'soft.comment',
				],'soft.id'),
			],
		]);

		$sort = $dataProvider->getSort();
		$countTables = ['hitsCount'=>'soft_hits', 'compsCount'=>'soft_in_comps'];
		foreach (array_keys($countTables) as $attribute) {
			$sort->attributes[$attribute] = [
				'asc'=>[$attribute=>SORT_ASC, 'soft.id'=>SORT_ASC],
				'desc'=>[$attribute=>SORT_DESC, 'soft.id'=>SORT_ASC],
				'default'=>SORT_DESC,
			];
		}
		// Название включает производителя. Для сортировки по счётчикам эта связь не нужна.
		QueryHelper::joinForSort($dataProvider,['descr'=>'manufacturer','manufacturers_id'=>'manufacturer']);
		// Считаем только выбранный показатель и учитываем каждую существующую ОС один раз.
		foreach (array_intersect_key($countTables, $sort->getAttributeOrders()) as $attribute => $table) {
			$counts = (new Query())->select(["$table.soft_id", 'total'=>'COUNT(DISTINCT comps.id)'])
				->from($table)->innerJoin('comps', "comps.id = $table.comp_id")->groupBy("$table.soft_id");
			$query->select(['soft.*', $attribute=>'COALESCE(totals.total, 0)'])
				->leftJoin(['totals'=>$counts], 'totals.soft_id = soft.id');
		}

		$this->load($params);
		if (!$this->validate()) return $dataProvider;

		// Членство в выбранном списке не должно умножать строки по числу других списков ПО.
		$members=(new Query())->select('soft_id')->from('soft_in_lists')
			->andFilterWhere(['list_id'=>$this->soft_lists_ids]);
		if ($members->where) $query->andWhere(['soft.id'=>$members]);

		QueryHelper::joinForFilter($query,$this,['descr'=>'manufacturer']);
		$query->andFilterWhere(['soft.id'=>$this->id,'soft.manufacturers_id'=>$this->manufacturers_id])
			->andFilterWhere(['or like','CONCAT(manufacturers.name,soft.descr)',StringHelper::explode($this->descr,'|',true,true)])
			->andFilterWhere(['or like','soft.comment',StringHelper::explode($this->comment,'|',true,true)])
			->andFilterWhere(['or like','soft.items',StringHelper::explode($this->items,'|',true,true)]);

        return $dataProvider;
    }
}
