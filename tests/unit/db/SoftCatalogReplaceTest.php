<?php

namespace tests\unit\db;

use app\console\commands\SyncController;
use app\console\ConsoleException;
use app\models\Manufacturers;
use app\models\Soft;
use Codeception\Test\Unit;
use Yii;

/** Замена справочника с локальными дублями и более старым источником. */
class SoftCatalogReplaceTest extends Unit
{
	/** Проверяет выбор ID, откат при конфликте паспортов и повторный импорт. */
	public function testReplaceDuplicates(): void
	{
		$db=Yii::$app->db;
		$rescan=Soft::$disable_rescan;
		Soft::$disable_rescan=true;
		$tables=['soft','soft_in_comps'];
		try {
			// Изолируем каталог, чтобы --replace не удалял продукты DEMO.
			foreach ($tables as $table) {
				$db->createCommand("CREATE TEMPORARY TABLE [[copy_$table]] LIKE [[$table]]")->execute();
				$db->createCommand("CREATE TEMPORARY TABLE [[$table]] LIKE [[copy_$table]]")->execute();
			}
			$vendor=Manufacturers::find()->one();
			foreach ([10270,10271] as $id) {
				$db->createCommand()->insert('soft',[
					'id'=>$id,'manufacturers_id'=>$vendor->id,'descr'=>'WinSCP',
					'items'=>'local','updated_at'=>'2025-01-01 00:00:00',
				])->execute();
			}
			$card=Soft::findOne(10270)->attributes;
			$card['id']=42;
			$card['name']=$vendor->name.' WinSCP';
			$card['items']='remote';
			$card['updated_at']='2018-01-01 00:00:00';
			$sync=$this->controller($card,$vendor);
			$this->assertEquals(10270,$sync->getLocalObject('Soft',$card)->id);
			$sync=$this->controller($card,$vendor);
			$sync->replace=false;
			try {
				$sync->getLocalObject('Soft',$card);
				$this->fail('Обычная синхронизация должна отклонить дубли.');
			} catch (ConsoleException $error) {
				$this->assertSame('Got multiple objects with same name',$error->getMessage());
			}

			// Обе карточки защищены. Изменение первой должно откатиться.
			$db->createCommand()->batchInsert('soft_in_comps',['comp_id','soft_id'],[[9400,10270],[9401,10271]])->execute();
			try {
				$this->controller($card,$vendor)->actionSoft('https://example.test/api');
				$this->fail('Ожидался конфликт паспортов.');
			} catch (ConsoleException $error) {
				$this->assertStringContainsString('паспортные привязки ПО: 10271',$error->getMessage());
			}
			$this->assertSame('local',Soft::findOne(10270)->items);
			$db->createCommand()->delete('soft_in_comps',['soft_id'=>10270])->execute();
			// Сохраняем карточку с паспортом, хотя её ID больше.
			for ($run=0;$run<2;$run++) {
				$this->controller($card,$vendor)->actionSoft('https://example.test/api');
				$this->assertEquals([10271],Soft::find()->select('id')->column());
				$saved=Soft::findOne(10271);
				$this->assertSame('remote',$saved->items);
				$this->assertSame($card['updated_at'],$saved->updated_at);
				$this->assertEquals(10271,$db->createCommand('SELECT soft_id FROM soft_in_comps')->queryScalar());
			}
		} finally {
			Soft::$disable_rescan=$rescan;
			foreach ($tables as $table) {
				$db->createCommand("DROP TEMPORARY TABLE IF EXISTS [[$table]], [[copy_$table]]")->execute();
			}
		}
	}

	/** Подставляет выгрузку без HTTP и оставляет производителя без изменений. */
	private function controller(array $card, Manufacturers $vendor): SyncController
	{
		$sync=$this->getMockBuilder(SyncController::class)->setConstructorArgs(['sync',Yii::$app])
			->onlyMethods(['loadRemote','getLoadedClass'])->getMock();
		$sync->method('getLoadedClass')->willReturnMap([
			['Soft',[42=>$card]],['Manufacturers',[$vendor->id=>$vendor->attributes]],
		]);
		$sync->storeSynced('Manufacturers',$vendor->name,$vendor);
		$sync->replace=true;
		return $sync;
	}
}
