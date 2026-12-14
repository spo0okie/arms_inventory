<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * Поиск/фильтрация журнала интеграций (грид index).
 * Журнал только читается — записи создаются реестром интеграций.
 */
class IntegrationsLogSearch extends IntegrationsLog
{
	public function rules()
	{
		return [
			[['id', 'object_id', 'parent_id'], 'integer'],
			[['created_at', 'provider', 'action', 'class', 'result', 'ext_login', 'message', 'users_id'], 'safe'],
		];
	}

	public function scenarios()
	{
		// обходим scenarios() родителя (ArmsModel) — фильтры это отдельная модель
		return Model::scenarios();
	}

	/**
	 * @param array $params
	 * @param string[]|null $columns Видимые поля журнала.
	 * @return ActiveDataProvider
	 */
	public function search($params, $columns = null)
	{
		$query=IntegrationsLog::find()->with($this->attributesJoins($columns));

		$dataProvider = new ActiveDataProvider([
			'query' => $query,
			'sort' => ['defaultOrder' => ['id' => SORT_DESC]],
			'pagination' => ['pageSize' => 100],
		]);

		$this->load($params);

		if (!$this->validate()) {
			return $dataProvider;
		}

		QueryHelper::joinForFilter($query,$this,['users_id'=>'user']);
		$query->andFilterWhere(['integrations_log.id' => $this->id]);
		$query->andFilterWhere(['integrations_log.object_id' => $this->object_id]);
		$query->andFilterWhere(['integrations_log.result' => $this->result]);
		foreach (['provider','action','class','ext_login','message'] as $field) {
			$query->andFilterWhere(QueryHelper::querySearchString($this->getAttributeFilter($field),$this->$field));
		}
		$query->andFilterWhere(QueryHelper::querySearchNumberOrDate('integrations_log.created_at', $this->created_at));
		//users_id как поле фильтра переиспользуем под поиск по имени инициатора
		$query->andFilterWhere(QueryHelper::querySearchString('users.Ename', $this->users_id));

		return $dataProvider;
	}
}
