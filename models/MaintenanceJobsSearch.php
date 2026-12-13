<?php

namespace app\models;

use app\helpers\QueryHelper;
use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * MaintenanceJobsSearch represents the model behind the search form of `app\models\MaintenanceJobs`.
 */
class MaintenanceJobsSearch extends MaintenanceJobs
{

	public $disablePagination=false;
	public $ids;
	public $objects;
	public $schedule;
	
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'schedules_id', 'services_id'], 'integer'],
            [['name', 'description', 'links', 'updated_at', 'updated_by','schedule','objects'], 'safe'],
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

	/** Выбирает строки списка или ветви. Данные для ячеек готовятся по видимым колонкам. */
	public function search($params)
	{
		$query=MaintenanceJobs::find();
		// Сохраняем ограничения вкладки при ошибке в пользовательских фильтрах.
		if ($this->ids!==null) $query->andWhere(['in','maintenance_jobs.id',$this->ids]);
		if (!$this->archived) $query->andWhere(['not',['maintenance_jobs.archived'=>1]]);

		$provider=new ActiveDataProvider([
			'query'=>$query,
			'pagination'=>$this->disablePagination ? false : ['pageSize'=>Yii::$app->request->get('per-page',100)],
		]);
		$this->load($params);
		if (!$this->validate()) return $provider;

		$query->andFilterWhere(['like','maintenance_jobs.name',$this->name])
			->andFilterWhere(['like','maintenance_jobs.description',$this->description])
			->andFilterWhere(['like','maintenance_jobs.links',$this->links]);

		// Несколько совпадений по объектам не должны размножать строки перед пагинацией.
		if ($this->objects!==null && $this->objects!=='') {
			$filter=MaintenanceJobs::find()->select('maintenance_jobs.id')
				->joinWith($this->getAttributeJoins('objects'),false)
				->andFilterWhere(QueryHelper::querySearchString(['AND/OR',
					'IFNULL(comps.name,"")',
					'IFNULL(techs.num,"")',
					'IFNULL(techs.hostname,"")',
					'IFNULL(services.name,"")',
				],$this->objects));
			$query->andWhere(['in','maintenance_jobs.id',$filter]);
		}
		// ID относится к прямому назначению, текст колонки — к расписанию с учётом наследования.
		$query->andFilterWhere(['maintenance_jobs.schedules_id'=>$this->schedules_id]);
		if ($this->schedule!==null && $this->schedule!=='') {
			$condition=QueryHelper::querySearchString(['AND/OR',
				'IFNULL(schedules.name,"")',
				'IFNULL(schedules.description,"")',
			],$this->schedule);
			$query->andWhere(['in','maintenance_jobs.id',MaintenanceJobs::inheritedLinkIds('schedule',$condition)]);
		}
		return $provider;
	}
}
