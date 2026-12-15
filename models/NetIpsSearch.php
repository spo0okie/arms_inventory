<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\Query;
use app\helpers\StringHelper;

/**
 * NetIpsSearch represents the model behind the search form of `app\models\NetIps`.
 */
class NetIpsSearch extends NetIps
{
	
	public $network;
	public $attached;
	/** В гриде это режим показа, у самого адреса статус вычисляется по сети. */
	public $archived;
	public $vlan;
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'addr', 'mask'], 'integer'],
            [['text_addr','network','vlan','attached','comment'], 'safe'],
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
	public function search(array $params): ActiveDataProvider
	{
		// В основной выборке только связи с одним объектом, в ячейке все назначения IP.
		$query=NetIps::find()->with([
			'network.netVlan.netDomain.marker','network.segment.marker','techs.state.marker','comps','users',
		]);
		$relations=['network'=>'network','vlan'=>'network.netVlan'];
		$dataProvider=new ActiveDataProvider([
			'query'=>$query,
			'sort'=>[
				'defaultOrder'=>['id'=>SORT_ASC],
				'attributes'=>QueryHelper::stableSortAttributes([
					'id'=>'net_ips.id',
					'text_addr'=>'net_ips.addr',
					'network'=>'networks.addr',
					'vlan'=>'net_vlans.vlan',
					'comment'=>'net_ips.comment',
				],'net_ips.id'),
			],
		]);
		// Ошибочный ввод не должен менять единицу выдачи или отключать выбранную сортировку.
		QueryHelper::joinForSort($dataProvider,$relations);
		QueryHelper::filterArchived($query,$this->archived);
		$this->load($params);
		if (!$this->validate()) return $dataProvider;

		QueryHelper::joinForFilter($query,$this,$relations);
		$query
			->andFilterWhere(['or like', 'concat(net_ips.text_addr,"(",IFNULL(net_ips.name,""))', StringHelper::explode($this->text_addr,'|',true,true)])
			->andFilterWhere(['or like', 'concat(networks.text_addr,"/",networks.mask,"(",IFNULL(networks.name,""))', StringHelper::explode($this->network,'|',true,true)])
			->andFilterWhere(['or like', 'concat(net_vlans.name," (",net_vlans.vlan)', StringHelper::explode($this->vlan,'|',true,true)])
			->andFilterWhere(['or like', 'net_ips.comment', StringHelper::explode($this->comment,'|',true,true)]);

		// Независимые коллекции проверяем по отдельности. Совпадения не перемножают строки.
		$attached=StringHelper::explode($this->attached,'|',true,true);
		if ($attached) {
			$comps=(new Query())->select('ips_id')->from('ips_in_comps')
				->innerJoin('comps','comps.id=ips_in_comps.comps_id')->where(['or like','comps.name',$attached]);
			$techs=(new Query())->select('ips_id')->from('ips_in_techs')
				->innerJoin('techs','techs.id=ips_in_techs.techs_id')->where(['or like','techs.num',$attached]);
			$query->andWhere(['or',['net_ips.id'=>$comps],['net_ips.id'=>$techs]]);
		}
		return $dataProvider;
	}
}
