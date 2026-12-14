<?php

namespace tests\unit\models;

use app\generation\ModelFactory;
use app\models\SoftTagDecision;
use app\models\SoftTagDecisionHistory;
use Codeception\Test\Unit;
use Yii;

/** Установка определяется тегом, ОС, продуктом и точным написанием версии. */
class SoftTagDecisionTest extends Unit
{
	/** Различающиеся регистром версии имеют независимые решения и записи истории. */
	public function testVersionIdentity(): void
	{
		$transaction = Yii::$app->db->beginTransaction();
		try {
			$upper = ModelFactory::create(SoftTagDecision::class, ['overrides'=>['version'=>'1.0-RC']]);
			$key = $upper->getAttributes(['tag_id','comp_id','soft_id']);
			$lower = ModelFactory::create(SoftTagDecision::class, ['overrides'=>$key + ['version'=>'1.0-rc']]);

			// Форма может менять статус и обоснование, но не ключ установки.
			$upper->setAttributes(['tag_id'=>0,'comp_id'=>0,'soft_id'=>0,'version'=>$lower->version]);
			$this->assertSame($key + ['version'=>'1.0-RC'], $upper->getAttributes([...array_keys($key),'version']));
			foreach ([$upper, $lower] as $decision) {
				$filter = $key + ['version'=>$decision->version];
				$this->assertSame([$decision->id], SoftTagDecision::find()->select('id')->where($filter)->column());
				$this->assertSame([$decision->id], SoftTagDecisionHistory::find()->select('master_id')->where($filter)->column());
			}
		} finally {
			$transaction->rollBack();
		}
	}
}
