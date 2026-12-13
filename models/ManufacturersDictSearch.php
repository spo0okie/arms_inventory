<?php

namespace app\models;

use app\helpers\QueryHelper;
use app\helpers\StringHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * Поиск по варианту написания и каноническому названию производителя.
 */
class ManufacturersDictSearch extends ManufacturersDict
{
	/** @var string|null Текст из колонки. Параметр manufacturers_id остаётся точным фильтром ссылок. */
	public $manufacturerName;

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['id', 'manufacturers_id'], 'integer'],
            ['manufacturerName', 'string'],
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
		$query=ManufacturersDict::find()->with($this->attributesJoins($columns));
		// Сохраняем ключ сортировки грида. При равных названиях порядок страниц задаёт ID записи.
		$provider=new ActiveDataProvider([
			'query'=>$query,
			'sort'=>['attributes'=>[
				'id'=>['asc'=>['manufacturers_dict.id'=>SORT_ASC],'desc'=>['manufacturers_dict.id'=>SORT_DESC]],
				'word',
				'manufacturers_id'=>[
					'asc'=>['manufacturers.name'=>SORT_ASC,'manufacturers_dict.id'=>SORT_ASC],
					'desc'=>['manufacturers.name'=>SORT_DESC,'manufacturers_dict.id'=>SORT_ASC],
				],
			]],
		]);
		$this->load($params);
		$name=$this->validate()?trim((string)$this->manufacturerName):'';
		// JOIN для поиска и сортировки нужен даже при скрытой колонке. Для одного ID он лишний.
		if ($name!=='' || $provider->sort->getAttributeOrder('manufacturers_id')!==null)
			$query->joinWith('manufacturers',false);
		if ($this->hasErrors()) return $provider;

		$query->andFilterWhere([
			'manufacturers_dict.id'=>$this->id,
			'manufacturers_dict.manufacturers_id'=>$this->manufacturers_id,
		])->andFilterWhere(['or like','manufacturers_dict.word',StringHelper::explode($this->word,'|',true,true)])
			->andFilterWhere(QueryHelper::querySearchString('manufacturers.name',$name));
		return $provider;
	}
}
