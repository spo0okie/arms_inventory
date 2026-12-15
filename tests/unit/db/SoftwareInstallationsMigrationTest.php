<?php

namespace tests\unit\db;

use app\migrations\M261215120000SoftwareInstallations;
use app\models\SoftHits;
use app\models\links\TagsLinks;
use Codeception\Test\Unit;
use Yii;

/** Повторный запуск миграции после сбоя при создании уникального индекса. */
class SoftwareInstallationsMigrationTest extends Unit
{
	/** Проверяет старые дубли, разные версии в JSON и сохранение архивных назначений. */
	public function testRetryWithDuplicateHits(): void
	{
		$db = Yii::$app->db;
		$tables = ['soft_hits','tags_links','tags','comps'];
		try {
			// Временные таблицы видны только текущему соединению. Дамп DEMO остаётся без изменений.
			foreach ($tables as $table) {
				// MariaDB требует разных имён у таблицы и источника LIKE.
				$db->createCommand("CREATE TEMPORARY TABLE [[copy_$table]] LIKE [[$table]]")->execute();
				$db->createCommand("CREATE TEMPORARY TABLE [[$table]] LIKE [[copy_$table]]")->execute();
			}
			$db->createCommand('ALTER TABLE soft_hits DROP INDEX [[uq-hit-version]], DROP INDEX [[idx-product-version]]')->execute();
			$db->createCommand()->insert('comps',['id'=>3753,'domain_id'=>1,'name'=>'duplicate-test','os'=>'Linux'])->execute();
			// На второй ОС отпечаток читается, но прежнего продукта в нём больше нет.
			$db->createCommand()->insert('comps',[
				'id'=>3754,'domain_id'=>1,'name'=>'rescan-test','os'=>'Linux',
				'raw_soft'=>'{"publisher":"","name":"unknown-duplicate-test-package"}',
			])->execute();
			$db->createCommand()->batchInsert('soft_hits',['id','comp_id','soft_id','hits'],[
				[1,3753,1268,null], [2,3753,1268,null], [3,3753,1268,null],
				[4,3753,1269,'{"packages":[{"version":"1"},{"version":"2"}]}'],
				[5,3753,1269,'{"packages":[{"version":"2"},{"version":"3"}]}'],
				[6,3754,1268,null], [7,3754,1268,null],
			])->execute();
			// Два одинаковых назначения на удаляемых строках должны стать одним на первой.
			$db->createCommand()->insert('tags',['id'=>9001,'name'=>'archive','slug'=>'archive','archived'=>1])->execute();
			$db->createCommand()->batchInsert('tags_links',['tag_id','model_class','model_id'],[
				[9001,SoftHits::class,2],[9001,SoftHits::class,3],
			])->execute();
			$migration = new M261215120000SoftwareInstallations(['db'=>$db,'compact'=>true]);
			$migration->up();
			$migration->up();
			$this->assertSame(['','1','2','3'],SoftHits::find()->select('version')->orderBy(['soft_id'=>SORT_ASC,'version'=>SORT_ASC])->column());
			$this->assertEquals([1],TagsLinks::find()->select('model_id')->where(['tag_id'=>9001])->column());
			$this->assertCount(3,$db->createCommand("SHOW INDEX FROM soft_hits WHERE Key_name='uq-hit-version' AND Non_unique=0")->queryAll());
		} finally {
			foreach ($tables as $table) {
				$db->createCommand("DROP TEMPORARY TABLE IF EXISTS [[$table]], [[copy_$table]]")->execute();
				$db->schema->refreshTableSchema($table);
			}
		}
	}
}
