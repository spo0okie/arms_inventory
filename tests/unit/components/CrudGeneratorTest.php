<?php

namespace tests\unit\components;

use app\components\gridColumns\ItemColumn;
use app\controllers\ArmsBaseController;
use app\models\base\ArmsModel;
use Codeception\Test\Unit;
use Yii;
use yii\db\ColumnSchema;
use yii\db\Expression;
use yii\db\Query;
use yii\db\TableSchema;
use yii\gii\generators\crud\Generator;

/** Проверяет результат работы штатного Gii без записи файлов в каталоги приложения. */
class CrudGeneratorTest extends Unit
{
	/** Собирает файлы в памяти и проверяет синтаксис каждого сгенерированного представления. */
	private function generate(array $options=[]): array
	{
		$generator=new Generator($options+[
			'templates'=>['arms'=>'@app/templates/crud/arms'],
			'template'=>'arms',
			'modelClass'=>CrudGridRecord::class,
			'controllerClass'=>'app\controllers\CrudGridRecordController',
			'searchModelClass'=>'app\models\CrudGridRecordSearch',
		]);
		$this->assertTrue($generator->validate(),print_r($generator->errors,true));
		$files=[];
		foreach ($generator->generate() as $file) {
			token_get_all($file->content,TOKEN_PARSE);
			$files[basename($file->path)]=$file->content;
		}
		return $files;
	}

	/** Исполняет только нужный файл из результата генерации и сразу убирает его из runtime. */
	private function loadFile(string $content): mixed
	{
		$path=tempnam(Yii::getAlias('@runtime'),'crud-');
		try {
			file_put_contents($path,$content);
			return require $path;
		} finally {
			unlink($path);
		}
	}

	/** Общий index получает упорядоченные имена полей, включая имя объекта и ссылку. */
	public function testSharedList(): void
	{
		$files=$this->generate();
		$this->assertArrayNotHasKey('index.php',$files);
		$this->assertArrayNotHasKey('_search.php',$files);
		$this->assertSame(['id','name','parent_id','comment','archived'],$this->loadFile($files['columns.php']));
		$this->loadFile($files['CrudGridRecordController.php']);
		$this->assertTrue(is_subclass_of(\app\controllers\CrudGridRecordController::class,ArmsBaseController::class));
	}

	/** Ссылку сохраняем у title, а поле без описания выводим как текст. */
	public function testTitleWithoutSearch(): void
	{
		$files=$this->generate(['modelClass'=>CrudGridTitle::class,'searchModelClass'=>'']);
		$this->assertArrayNotHasKey('CrudGridRecordSearch.php',$files);
		$columns=$this->loadFile($files['columns.php']);
		$this->assertSame(['class'=>ItemColumn::class],$columns['title']);
		$this->assertSame('external_id',$columns['external_id']['value']);
		$this->assertSame('text',$columns['external_id']['format']);
	}

	/** Проверяем выборку со связью, пустое значение, фильтры и оба положения архивного переключателя. */
	public function testGeneratedSearch(): void
	{
		$this->loadFile($this->generate()['CrudGridRecordSearch.php']);
		$search=new \app\models\CrudGridRecordSearch();
		$search->archived=false;
		$rows=$search->search([],['name','parent_id'])->getModels();
		$this->assertCount(2,$rows);
		$this->assertNull($rows[0]->ancestor);
		$this->assertTrue($rows[1]->isRelationPopulated('ancestor'));
		$this->assertSame('Parent',$rows[1]->ancestor->name);
		$this->assertEmpty($search->search([],['name'])->query->with);

		$search->archived=true;
		$this->assertFalse($search->isAttributeSafe('archived'));
		$this->assertSame(3,$search->search([])->totalCount);
		$search->archived=false;
		$params=[$search->formName()=>['parent_id'=>1,'name'=>'hil']];
		$provider=$search->search($params);
		// В присоединённом источнике те же имена. Фильтры и архив относятся к основной записи.
		$other=(new Query())->select(new Expression("99 AS id, 'Other' AS name, 99 AS parent_id, 1 AS archived"));
		$provider->query->leftJoin(['other'=>$other],'1=1');
		$this->assertSame(1,$provider->getTotalCount());
		$this->assertSame('Child',$provider->getModels()[0]->name);
		$this->assertSame(0,$search->search([$search->formName()=>['name'=>'Missing']])->totalCount);
	}
}

/** Минимальная модель для Gii. Схема существует только в памяти, строки даёт SELECT без таблиц. */
class CrudGridRecord extends ArmsModel
{
	protected const FIELDS=['id'=>'integer','name'=>'string','parent_id'=>'integer','comment'=>'text','archived'=>'integer'];
	public $linksSchema=['parent_id'=>[self::class,'loader'=>'ancestor']];

	/** Описание колонок, доступное генератору без DDL. */
	public static function getTableSchema(): TableSchema
	{
		$schema=new TableSchema(['name'=>static::tableName(),'primaryKey'=>['id']]);
		foreach (static::FIELDS as $name=>$type) {
			$schema->columns[$name]=new ColumnSchema([
				'name'=>$name,'type'=>$type,'phpType'=>$type==='integer'?'integer':'string','isPrimaryKey'=>$name==='id',
			]);
		}
		return $schema;
	}

	/** Связь со специальным именем загрузчика должна выбираться из метаданных. */
	public function attributeData(): array
	{
		return ['parent_id'=>['Родитель','join'=>'ancestor']]+parent::attributeData();
	}

	/** Родитель записи. */
	public function getAncestor(): \yii\db\ActiveQuery
	{
		return $this->hasOne(self::class,['id'=>'parent_id']);
	}

	/** Две действующие записи с разными значениями флага и одна архивная. */
	public static function find(): \yii\db\ActiveQuery
	{
		$rows=(new Query())->select(new Expression("1 AS id, 'Parent' AS name, NULL AS parent_id, 0 AS archived"))
			->union((new Query())->select(new Expression("2, 'Child', 1, NULL")),true)
			->union((new Query())->select(new Expression("3, 'Retired', 1, 1")),true);
		return parent::find()->from([static::tableName()=>$rows])->orderBy([static::tableName().'.id'=>SORT_ASC]);
	}
}

/** Справочник без архива с нестандартным именем атрибута заголовка. */
class CrudGridTitle extends CrudGridRecord
{
	protected const FIELDS=['id'=>'integer','title'=>'string','external_id'=>'string'];
}
