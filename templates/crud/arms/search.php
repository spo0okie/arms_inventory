<?php

use yii\gii\generators\crud\Generator;
use yii\helpers\StringHelper;

/** @var Generator $generator */

$modelClass=StringHelper::basename($generator->modelClass);
$searchClass=StringHelper::basename($generator->searchModelClass);
$baseClass=$searchClass===$modelClass ? $modelClass.'Model' : $modelClass;
$hasArchive=in_array('archived',$generator->getColumnNames(),true);

// Gii сам выбирает правила и условия для типов БД. Архивом управляет переключатель общего списка.
$filters=new class(['modelClass'=>$generator->modelClass]) extends Generator {
	/** Убираем archived только из фильтров, не меняя общую схему модели и набор колонок. */
	public function getTableSchema()
	{
		$schema=clone parent::getTableSchema();
		unset($schema->columns['archived']);
		return $schema;
	}
};
echo "<?php\n";
?>

namespace <?= StringHelper::dirname(ltrim($generator->searchModelClass,'\\')) ?>;

use <?= ltrim($generator->modelClass,'\\') . ($baseClass===$modelClass ? '' : ' as '.$baseClass) ?>;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/** Фильтры общего списка модели <?= $modelClass ?>. */
class <?= $searchClass ?> extends <?= $baseClass . "\n" ?>
{
	/** {@inheritdoc} */
	public function rules()
	{
		return [
			<?= implode(",\n\t\t\t",$filters->generateSearchRules()) ?>,
		];
	}

	/** {@inheritdoc} */
	public function scenarios()
	{
		// В поиске доступны только собственные поля фильтра.
		return Model::scenarios();
	}

	/**
	 * @param array $params Параметры запроса.
	 * @param string[]|null $columns Видимые атрибуты для загрузки связей.
	 * @return ActiveDataProvider
	 */
	public function search($params,$columns=null)
	{
		$query=<?= $baseClass ?>::find();
		// Подгружаем связи из метаданных без размножения строк при пагинации.
		if ($joins=$this->attributesJoins($columns)) $query->with($joins);
<?php if ($hasArchive): ?>
		// При включённом архиве показываем все записи, включая действующие.
		if (!$this->archived) $query->andWhere(['or',['archived'=>0],['archived'=>null]]);
<?php endif; ?>

		$dataProvider=new ActiveDataProvider(['query'=>$query]);
		$this->load($params);
		if (!$this->validate()) return $dataProvider;

		<?= implode("\n\t\t",$filters->generateSearchConditions()) ?>
		return $dataProvider;
	}
}
