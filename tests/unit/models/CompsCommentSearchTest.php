<?php

namespace tests\unit\models;

use app\models\CompsSearch;
use Codeception\Test\Unit;
use Yii;

/** Проверяет фильтр комментария в списке ОС со всеми его JOIN. */
class CompsCommentSearchTest extends Unit
{
	/** Поиск по подстроке учитывает комментарий ОС при подсчёте и выборке строк. */
	public function testCommentFilter(): void
	{
		$db = Yii::$app->db;
		$transaction = $db->beginTransaction();
		try {
			$term = uniqid('рев');
			$db->createCommand()->insert('comps', ['os' => 'Linux', 'comment' => "До $term после"])->execute();
			$expectedId = (int)$db->getLastInsertID();

			// Та же строка в комментарии домена не должна включать вторую ОС в выдачу.
			$db->createCommand()->insert('domains', ['name' => uniqid('d'), 'comment' => $term])->execute();
			$db->createCommand()->insert('comps', ['os' => 'Linux', 'domain_id' => $db->getLastInsertID()])->execute();

			$provider = (new CompsSearch())->search(['CompsSearch' => ['comment' => $term]]);
			$this->assertEquals(1, $provider->getTotalCount());
			$this->assertEquals([$expectedId], $provider->getKeys());
		} finally {
			$transaction->rollBack();
		}
	}
}
