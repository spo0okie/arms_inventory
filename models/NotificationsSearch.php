<?php

namespace app\models;

use app\helpers\QueryHelper;
use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * NotificationsSearch — модель поиска/фильтрации очереди уведомлений
 * `app\models\Notifications` (свежие записи сверху).
 */
class NotificationsSearch extends Notifications
{
	public $disablePagination = false;
	public $ids;
	public $objects;   //поиск по получателю (текстом)

	/**
	 * {@inheritdoc}
	 */
	public function rules()
	{
		return [
			[['id', 'user_id', 'attempts'], 'integer'],
			[['event_key', 'subject', 'body', 'last_error', 'created_at', 'sent_at', 'objects'], 'safe'],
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
		$query = Notifications::find()->with(['user']);

		$dataProvider = new ActiveDataProvider([
			'query' => $query,
			'sort' => ['defaultOrder' => ['id' => SORT_DESC]],
			'pagination' => $this->disablePagination ? false :
				['pageSize' => Yii::$app->request->get('per-page', 100)],
		]);

		$this->load($params);

		if (!$this->validate()) {
			return $dataProvider;
		}

		QueryHelper::joinForFilter($query,$this,['objects'=>'user']);
		$query->andFilterWhere([
			'notifications.id' => $this->ids,
			'notifications.user_id' => $this->user_id,
			'notifications.attempts' => $this->attempts,
		]);

		$query->andFilterWhere(['like', 'notifications.event_key', $this->event_key])
			->andFilterWhere(['like', 'notifications.subject', $this->subject])
			->andFilterWhere(['like', 'notifications.body', $this->body])
			->andFilterWhere(['like', 'notifications.last_error', $this->last_error])
			->andFilterWhere(QueryHelper::querySearchNumberOrDate('notifications.created_at',$this->created_at,
				static fn($token,$column) => ['like',$column,$token]))
			->andFilterWhere(QueryHelper::querySearchNumberOrDate('notifications.sent_at',$this->sent_at,
				static fn($token,$column) => ['like',$column,$token]))
			->andFilterWhere(QueryHelper::querySearchString(['AND/OR',
				'IFNULL(users.Ename,"")',
				'IFNULL(users.Email,"")',
			], $this->objects));

		return $dataProvider;
	}
}
