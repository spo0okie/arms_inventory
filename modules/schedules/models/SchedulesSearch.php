<?php

namespace app\modules\schedules\models;

use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use app\helpers\StringHelper;

/**
 * SchedulesSearch represents the model behind the search form of `\app\modules\schedules\models\Schedules`.
 */
class SchedulesSearch extends Schedules
{
	/**
	 * @var bool|null показывать индивидуальные (безымянные) расписания (issue #139).
	 * null - брать из запроса (тумблер «Индивидуальные» в списке). Это служебный
	 * режим: обычно индивидуальные расписания смотрят со страницы их владельца.
	 */
	public $showIndividual=null;

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id'], 'integer'],
            [['name'], 'safe'],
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
		// Для исключения временных доступов проверяем только ACL. Дни и услуги читаем отдельно.
		$query=Schedules::find()->with(['providingServices','entries'])->joinWith(['acls'])
			->where(['acls.schedules_id'=>null,'schedules.override_id'=>null]);

		//индивидуальные (безымянные) расписания живут на страницах своих владельцев,
		//в общий список попадают только по явному требованию (тумблер «Индивидуальные»)
		if (!($this->showIndividual??Yii::$app->request->get('showIndividual',false)))
			$query->andWhere(['<>','schedules.name','']);

		$this->load($params);
		if ($this->validate()) {
			$query->andFilterWhere(['or like','schedules.name',StringHelper::explode($this->name??'','|',true,true)]);
		}
		// Без пагинации Yii знает число строк по полученным моделям.
		return new ActiveDataProvider([
			'query'=>$query,
			'pagination'=>false,
			// Старый индекс создавал два провайдера. Сохраняем параметр сортировки его ссылок.
			'sort'=>['sortParam'=>'dp-1-sort'],
		]);
	}
}
