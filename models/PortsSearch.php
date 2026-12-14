<?php

namespace app\models;

use app\helpers\QueryHelper;
use app\helpers\StringHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * PortsSearch represents the model behind the search form of `app\models\Ports`.
 */
class PortsSearch extends Ports
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id'], 'integer'],
            [['name', 'comment', 'techs_id', 'link_techs_id', 'link_arms_id', 'link_ports_id'], 'safe'],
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
     * Поиск по обеим сторонам соединения работает независимо от раскладки.
     *
     * @param array $params
     * @param string[]|null $columns Видимые поля для загрузки связей страницы
     *
     * @return ActiveDataProvider
     */
	public function search($params,$columns=null): ActiveDataProvider
	{
		$query=Ports::find()->with($this->attributesJoins($columns));
		$dataProvider=new ActiveDataProvider([
			'query'=>$query,
			'pagination'=>['pageSize'=>100],
			'sort'=>[
				'defaultOrder'=>['id'=>SORT_ASC],
				'attributes'=>QueryHelper::stableSortAttributes([
					'id'=>'ports.id',
					'name'=>'ports.name',
					'techs_id'=>'techs.num',
					'comment'=>'ports.comment',
				],'ports.id'),
			],
		]);
		QueryHelper::joinForSort($dataProvider,['techs_id'=>'tech']);
		$this->load($params);
		if (!$this->validate()) return $dataProvider;

		// Концы соединения могут фильтроваться одновременно. У каждого своё имя таблицы.
		QueryHelper::joinForFilter($query,$this,['techs_id'=>'tech','link_techs_id'=>'linkTech port_linked_techs']);
		$query
			->andFilterWhere(['or like', 'ports.name', StringHelper::explode($this->name,'|',true,true)])
			->andFilterWhere(['or like', 'techs.num', StringHelper::explode($this->techs_id,'|',true,true)])
			->andFilterWhere(['or',
				['or like', 'port_linked_techs.num', StringHelper::explode($this->link_techs_id,'|',true,true)],
				['or like', 'port_linked_ports.name', StringHelper::explode($this->link_techs_id,'|',true,true)],
			])
			->andFilterWhere(['or like', 'ports.comment', StringHelper::explode($this->comment,'|',true,true)]);
		return $dataProvider;
	}
}
