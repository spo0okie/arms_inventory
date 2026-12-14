<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use app\helpers\StringHelper;

/**
 * NetworksSearch represents the model behind the search form of `app\models\Networks`.
 */
class NetworksSearch extends Networks
{
	public $domain_id;
	public $domain;
	public $vlan;
	public $segment;
	
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id',  'addr', 'mask', 'router', 'dhcp'], 'integer'],
            [['name','vlan_id','vlan', 'domain_id','domain', 'comment', 'segments_id','segment'], 'safe'],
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
     * @param array $params
     * @return ActiveDataProvider
     */
	public function search(array $params): ActiveDataProvider
	{
		// Маркеры участвуют в выводе, фильтрам и сортировкам нужны только названия.
		$query=Networks::find()->with(['segment.marker','netVlan.netDomain.marker']);
		$relations=['domain'=>'netVlan.netDomain','vlan'=>'netVlan','segment'=>'segment'];
		$dataProvider=new ActiveDataProvider([
			'query'=>$query,
			'pagination'=>false,
			'sort'=>['attributes'=>QueryHelper::stableSortAttributes([
				'name'=>'networks.addr',
				'domain'=>'net_domains.name',
				'vlan'=>'net_vlans.vlan',
				'segment'=>'segments.name',
				'comment'=>'networks.comment',
			],'networks.id')],
		]);
		QueryHelper::joinForSort($dataProvider,$relations);

		$this->load($params);
		if (!$this->validate()) return $dataProvider;
		if (!$this->archived) $query->andWhere(['not',['IFNULL(networks.archived,0)'=>1]]);
		QueryHelper::joinForFilter($query,$this,$relations);
		$query
			->andFilterWhere(['or like', 'concat(networks.text_addr,"/",networks.mask,"(",IFNULL(networks.name,""))', StringHelper::explode($this->name,'|',true,true)])
			->andFilterWhere(['or like', 'concat(net_vlans.name," (",net_vlans.vlan)', StringHelper::explode($this->vlan,'|',true,true)])
			->andFilterWhere(['or like', 'net_domains.name', StringHelper::explode($this->domain,'|',true,true)])
			->andFilterWhere(['or like', 'segments.name', StringHelper::explode($this->segment,'|',true,true)])
			->andFilterWhere(['networks.segments_id'=>$this->segments_id])
			->andFilterWhere(['or like', 'networks.comment', StringHelper::explode($this->comment,'|',true,true)]);

		return $dataProvider;
	}
}
