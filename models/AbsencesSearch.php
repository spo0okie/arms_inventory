<?php

namespace app\models;

use app\helpers\QueryHelper;
use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * AbsencesSearch — модель поиска/фильтрации для `app\models\Absences`.
 */
class AbsencesSearch extends Absences
{
	public $disablePagination = false;
	public $ids;
	public $objects;   //поиск по сотруднику/организации (текстом)

	/**
	 * {@inheritdoc}
	 */
	public function rules()
	{
		return [
			[['id', 'user_id'], 'integer'],
			[['type', 'source', 'external_id', 'date_from', 'date_to', 'comment', 'updated_at', 'updated_by', 'objects'], 'safe'],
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
	 * @return ActiveDataProvider
	 */
	public function search($params)
	{
		// У записи один сотрудник. Фильтр по нему не требует отдельной выборки ID.
		$query = Absences::find()->with(['user']);

		$dataProvider = new ActiveDataProvider([
			'query' => $query,
			'pagination' => $this->disablePagination ? false :
				['pageSize' => Yii::$app->request->get('per-page', 100)],
		]);

		$this->load($params);

		if (!$this->validate()) return $dataProvider;

		QueryHelper::joinForFilter($query,$this,['objects'=>'user']);
		$query->andFilterWhere([
			'absences.id' => $this->ids,
			'absences.user_id' => $this->user_id,
			'absences.type' => $this->type,
			'absences.source' => $this->source,
		]);

		$query->andFilterWhere(['like', 'absences.external_id', $this->external_id])
			->andFilterWhere(['like', 'absences.comment', $this->comment])
			// Подстановки проверяют саму дату, обычные значения задают пересечение интервалов.
			->andFilterWhere(QueryHelper::querySearchNumberOrDate('absences.date_from',$this->date_from,
				static fn($token) => ['>=', 'absences.date_to', $token]))
			->andFilterWhere(QueryHelper::querySearchNumberOrDate('absences.date_to',$this->date_to,
				static fn($token) => ['<=', 'absences.date_from', $token]))
			->andFilterWhere(QueryHelper::querySearchString('IFNULL(users.Ename,"")', $this->objects));

		return $dataProvider;
	}
}
