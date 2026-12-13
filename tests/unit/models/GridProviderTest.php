<?php

namespace tests\unit\models;

use app\generation\ModelFactory;
use app\models\Contracts;
use app\models\ContractsStates;
use app\models\Currency;
use app\models\OrgInet;
use app\models\OrgPhones;
use app\tests\_support\GridQueryCountTrait;
use Codeception\Test\Unit;
use Yii;

/** Проверка общих ссылок и денежных полей у интернет-подключений и телефонов. */
class GridProviderTest extends Unit
{
	use GridQueryCountTrait;

	/** Оба денежных поля используют валюту одной услуги. Скрытые документы при этом не нужны. */
	public function testProviderLinks(): void
	{
		foreach (['org-inet'=>OrgInet::class,'org-phones'=>OrgPhones::class] as $view=>$class) {
			$rows=$class::find()->all();
			$this->assertNotEmpty($rows);
			$this->prepareGridColumns("views/$view",$rows,['places_id','charge','cost','services_id']);
			$this->assertSame(0,$this->queryCount(function () use ($rows) {
				foreach ($rows as $row) {
					$row->place;
					$row->service?->currency;
					if ($row->service) $this->assertFalse($row->service->isRelationPopulated('contracts'));
				}
			}),$view);
		}
	}

	/** Услуга привязана к замене договора, неоплаченные документы относятся к разным версиям. */
	public function testContractVersionsAndPayments(): void
	{
		$tx=Yii::$app->db->beginTransaction();
		try {
			$currency=Currency::find()->one();
			$state=ContractsStates::find()->where(['unpaid'=>1])->one();
			$create=static fn(array $fields)=>ModelFactory::create(Contracts::class,[
				'empty'=>true,'overrides'=>$fields+['is_successor'=>0,'currency_id'=>$currency->id,'state_id'=>$state->id],
			]);
			$main=$create([]);
			$version=$create(['parent_id'=>$main->id,'is_successor'=>1]);
			$first=$create(['parent_id'=>$main->id,'total'=>10]);
			$second=$create(['parent_id'=>$version->id,'total'=>20]);
			$third=$create(['parent_id'=>$second->id,'total'=>30]);
			$selected=Contracts::findOne($version->id);
			Contracts::loadGridPayments([$selected]);
			$sql=$this->queryCount(function () use ($selected,$first,$second,$third,$currency) {
				$docs=$selected->allChildren;
				$this->assertEqualsCanonicalizing([$first->id,$second->id,$third->id],array_column($docs,'id'));
				foreach ($docs as $doc) {
					$this->assertTrue((bool)$doc->isUnpaid);
					$this->assertEquals($currency->id,$doc->currency->id);
				}
			});
			$this->assertSame(0,$sql);
		} finally {
			$tx->rollBack();
		}
	}

	/** Договор счёта, вложенные документы, суммы по валютам и срок задолженности не меняются. */
	public function testInternetDocuments(): void
	{
		$rows=OrgInet::find()->orderBy('id')->all();
		$expected=$this->documents($rows);
		$this->assertNotEmpty(array_filter(array_column($expected,0)));
		$rows=OrgInet::find()->orderBy('id')->all();
		$this->prepareGridColumns('views/org-inet',$rows,['networks_ids','account','totalUnpaid']);
		$this->assertSame(0,$this->queryCount(function () use ($rows,$expected) {
			$this->assertSame($expected,$this->documents($rows));
		}));
	}

	/** Включаем признак активности документа и маркеры подсетей из вложенных представлений. */
	private function documents(array $rows): array
	{
		$result=[];
		foreach ($rows as $row) {
			$service=$row->service;
			$contract=$service?->contracts[0]??null;
			$result[]=[$contract?->id,$contract?->successor?->id,$service?->totalUnpaid,$service?->firstUnpaid,
				array_column($service?->docs??[],'id'),
				array_map(static fn($net)=>$net->segment?->marker?->id,$row->networks)];
		}
		return $result;
	}
}
