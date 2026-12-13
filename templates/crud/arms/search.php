<?php

use yii\db\Schema;
use yii\gii\generators\crud\Generator;
use yii\helpers\StringHelper;

/** @var Generator $generator */

$modelClass=StringHelper::basename($generator->modelClass);
$searchClass=StringHelper::basename($generator->searchModelClass);
$baseClass=$searchClass===$modelClass ? $modelClass.'Model' : $modelClass;
$hasArchive=in_array('archived',$generator->getColumnNames(),true);

// Gii выбирает правила валидации. Архивом управляет переключатель общего списка.
$filters=new class(['modelClass'=>$generator->modelClass]) extends Generator {
	/** Убираем archived только из фильтров, не меняя общую схему модели и набор колонок. */
	public function getTableSchema()
	{
		$schema=clone parent::getTableSchema();
		unset($schema->columns['archived']);
		return $schema;
	}
};
// Сохраняем выбор Gii между точным сравнением и LIKE, но указываем владельца поля.
$exactTypes=[
	Schema::TYPE_TINYINT,Schema::TYPE_SMALLINT,Schema::TYPE_INTEGER,Schema::TYPE_BIGINT,
	Schema::TYPE_BOOLEAN,Schema::TYPE_FLOAT,Schema::TYPE_DOUBLE,Schema::TYPE_DECIMAL,Schema::TYPE_MONEY,
	Schema::TYPE_DATE,Schema::TYPE_TIME,Schema::TYPE_DATETIME,Schema::TYPE_TIMESTAMP,
];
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
		$table=<?= $baseClass ?>::tableName();
		// Подгружаем связи из метаданных без размножения строк при пагинации.
		if ($joins=$this->attributesJoins($columns)) $query->with($joins);
<?php if ($hasArchive): ?>
		// При включённом архиве показываем все записи, включая действующие.
		if (!$this->archived) $query->andWhere(['or',[$table.'.archived'=>0],[$table.'.archived'=>null]]);
<?php endif; ?>

		$dataProvider=new ActiveDataProvider(['query'=>$query]);
		$this->load($params);
		if (!$this->validate()) return $dataProvider;

<?php foreach ($filters->getTableSchema()->columns as $column): ?>
		$query->andFilterWhere(['<?= in_array($column->type,$exactTypes,true) ? '=' : 'like' ?>',$table.'.<?= $column->name ?>',$this-><?= $column->name ?>]);
<?php endforeach; ?>
		return $dataProvider;
	}
}
