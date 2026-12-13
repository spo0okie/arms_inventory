<?php

namespace app\models;

use app\helpers\QueryHelper;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * Поиск сканов по пути загруженного файла и идентификатору.
 */
class ScansSearch extends Scans
{
    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['id'], 'integer'],
            [['file'], 'string'],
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

	/** Фильтрует список до подсчёта строк и разбиения на страницы. */
	public function search($params): ActiveDataProvider
	{
		$query=Scans::find();
		$provider=new ActiveDataProvider(['query'=>$query]);
		$this->load($params);
		if (!$this->validate()) return $provider;

		// В колонке виден полный путь, поэтому поиск учитывает и каталог, и имя файла.
		$query->andFilterWhere(['scans.id'=>$this->id])
			->andFilterWhere(QueryHelper::querySearchString('scans.file',$this->file));
		return $provider;
	}
}
