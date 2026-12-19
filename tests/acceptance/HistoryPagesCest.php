<?php

use app\helpers\StringHelper;
use PHPUnit\Framework\Assert;
use yii\helpers\FileHelper;

class HistoryPagesCest
{
	
	public function _failed($test, $fail)
	{
		Helper\Acceptance::$testsFailed = true;
	}
	
	/** Ссылка на удалённый объект ведёт к журналу, даже когда карточки уже нет. */
	public function deletedObject(AcceptanceTester $I): void
	{
		// Ищем удалённую запись в DEMO без привязки к конкретному ID.
		$record=\app\models\AclsHistory::find()
			->where(['changed_attributes'=>\app\models\HistoryModel::DELETED_FLAG])
			->andWhere(['not in','master_id',\app\models\Acls::find()->select('id')])
			->one();
		Assert::assertNotNull($record);
		foreach (['ttip','view'] as $action) {
			$I->amOnPage("/acls/$action?id=".$record->master_id);
			$I->seeResponseCodeIs(404);
			$I->see('Объект удалён');
			$I->seeLink('Открыть журнал изменений');
		}
		$I->click('Открыть журнал изменений');
		$I->seeResponseCodeIs(200);
		$I->see('Объект удалён','.badge');
	}

	protected function classesProvider()
	{
		Helper\Yii2::initFromFilename('test-web.php');
		// Демо-история загружена в bootstrap; не удаляем данные других провайдеров.
		
		$classes=[];
		$modelsPath = __DIR__.'/../../models';
		$modelFiles = FileHelper::findFiles($modelsPath, [
			'only' => ['*.php'],
			'recursive' => true,
		]);
		
		foreach ($modelFiles as $file) {
			$relativePath = str_replace($modelsPath . DIRECTORY_SEPARATOR, '', $file);
			$classPath = str_replace(['/', '\\'], '\\', rtrim($relativePath, '.php'));
			$className = 'app\\models\\' . str_replace('.php', '', $classPath);
			
			//проверяем что это класс истории
			if (!StringHelper::endsWith($className, 'History')) continue;
			$classes[]=['class'=>$className];
		}
		return $classes;
	}
	
	/**
	 * @dataProvider classesProvider
	 * @return void
	 */
    public function testHistoryClass(AcceptanceTester $I, \Codeception\Example $example)
    {
		$className=$example['class'];
		// Проверим, действительно ли это класс и он существует
		Assert::assertTrue(class_exists($className), "Class $className exists");
		//выясняем кто у нас мастер-класс
		$masterClass=str_replace('History','',$className);
		//проверяем наличие мастер-класса
		Assert::assertTrue(class_exists($masterClass), "Master class $masterClass exists");
		//выбираем самый часто изменяемый master_id для этого класса
		$id=$className::find()
			->select(['master_id', 'cnt' => 'COUNT(*)'])
			->where('exists (SELECT 1 FROM '.$masterClass::tableName().' m WHERE m.id = '.$className::tableName().'.master_id)')
			->groupBy('master_id')
			->orderBy(['cnt' => SORT_DESC])
			->limit(1)
			->asArray()
			->one()['master_id'] ?? null;
		
		// Проверяем что история есть
		Assert::assertTrue($id !== null, "History records for $className exists");
		$route='history/journal?class='.$className.'&id='.$id;
		$I->amOnPage("/$route");
		$I->seeResponseCodeIs(200,"GET $route is accessible");
    }
}
