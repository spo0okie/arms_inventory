<?php

namespace tests\unit\components;

use app\components\DynaGridWidget;
use app\helpers\FieldsHelper;
use app\models\Comps;
use app\models\links\LicGroupsInArms;
use app\models\links\LicGroupsInComps;
use app\models\links\LicGroupsInUsers;
use app\models\Techs;
use app\models\Users;
use Codeception\Test\Unit;
use yii\data\ArrayDataProvider;

/** Повторное использование колонок одной модели в таблице связанных записей. */
class RelatedGridColumnsTest extends Unit
{
	/** На соседних вкладках одинаковый путь object ведёт к разным моделям. */
	public function testPrototypeDependsOnRelationOwner(): void
	{
		$links=[
			LicGroupsInUsers::class=>Users::class,
			LicGroupsInComps::class=>Comps::class,
			LicGroupsInArms::class=>Techs::class,
		];
		foreach ($links as $owner=>$expected) {
			[$model]=(new $owner())->getLinkedAttr('object.id');
			$this->assertInstanceOf($expected,$model);
			// Следующее обращение того же владельца повторно использует его прототип.
			$this->assertSame($model,(new $owner())->getLinkedAttr('object.name')[0]);
		}
		$this->assertSame((new Techs())->getAttributeIndexLabel('num'),
			(new LicGroupsInArms())->getAttributeIndexLabel('object.num'));
	}

	/** Путь задаёт вызывающая таблица. Формат и строковые значения не становятся функциями PHP. */
	public function testRelatedPathsAndFilters(): void
	{
		$columns=FieldsHelper::addFieldColumns(['comment'=>['label'=>'Связь']], 'owner', [
			'name',
			'date'=>[
				'attribute'=>'created_at', 'value'=>'profile.created_at', 'format'=>'date',
				'filterAttribute'=>'dateFrom', 'filterType'=>'date', 'filterWidgetOptions'=>[],
			],
			'alias'=>['value'=>'trim', 'model'=>new \stdClass(), 'attribute'=>'login'],
		]);

		$this->assertSame('Связь',$columns['comment']['label']);
		$this->assertArrayHasKey('owner.name',$columns);
		$this->assertSame([
			'attribute'=>'owner.created_at', 'value'=>'owner.profile.created_at',
			'format'=>'date', 'filter'=>false,
		],$columns['owner.date']);
		$this->assertSame('owner.trim',$columns['owner.alias']['value']);
		$this->assertSame('login',$columns['owner.alias']['modelAttribute']);
	}

	/** При отсутствии связи не вызываем обработчики, которым нужен объект. */
	public function testMissingRelation(): void
	{
		$columns=FieldsHelper::addFieldColumns([], 'owner', [
			'name'=>[
				'value'=>static fn(object $owner) => $owner->name,
				'contentOptions'=>static fn(object $owner) => ['title'=>$owner->name],
			],
		]);
		$column=$columns['owner.name'];
		$row=(object)['owner'=>(object)['name'=>'A']];
		$this->assertSame('A',$column['value']($row));
		$this->assertSame(['title'=>'A'],$column['contentOptions']($row));
		$row->owner=null;
		$this->assertNull($column['value']($row));
		$this->assertSame([],$column['contentOptions']($row));
	}

	/** Подготовка видимой колонки выполняется один раз, до первого value, только для ОС выбранной страницы. */
	public function testPrepareRelatedPage(): void
	{
		$events=[];
		$rows=[];
		foreach (['A','B','C',null,'D','E'] as $i=>$name) {
			$row=new LicGroupsInComps(['id'=>$i+1]);
			$row->populateRelation('object',$name===null ? null : new Comps(['name'=>$name]));
			$rows[]=$row;
		}
		$columns=FieldsHelper::addFieldColumns([], 'object', [
			'name'=>[
				'preparePage'=>static function (array $models) use (&$events) {
					$events[]=array_map(static fn(Comps $os) => $os->name,$models);
				},
				'value'=>static function (Comps $os) use (&$events) {
					$events[]=$os->name;
					return $os->name;
				},
			],
		]);
		// Вторая страница содержит одну отсутствующую связь и две ОС.
		DynaGridWidget::widget([
			'id'=>'test-related-page', 'model'=>new LicGroupsInComps(), 'columns'=>$columns,
			'allowPageSetting'=>false, 'docsPanel'=>false,
			'dataProvider'=>new ArrayDataProvider([
				'allModels'=>$rows, 'key'=>'id',
				'pagination'=>['pageSize'=>3,'page'=>1,'route'=>'lic-groups/view'],
			]),
		]);
		$this->assertSame([['D','E'],'D','E'],$events);
	}
}
