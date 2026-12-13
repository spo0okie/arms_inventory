<?php

namespace tests\unit\components;

use app\components\ListObjectsWidget;
use app\models\Comps;
use Codeception\Test\Unit;
use DOMDocument;
use DOMXPath;
use Yii;

/** Проверки разделителей в HTML при скрытом и открытом архиве. */
class ListObjectsWidgetTest extends Unit
{
	/** Возвращает видимое содержимое списка, обозначая переносы символом перевода строки. */
	private function visibleText(string $html): string
	{
		$document=new DOMDocument();
		$document->loadHTML('<div>'.$html.'</div>');
		$xpath=new DOMXPath($document);
		foreach ($xpath->query('//*[contains(@style,"display:none")]') as $hidden) {
			$hidden->parentNode->removeChild($hidden);
		}
		foreach ($xpath->query('//br') as $break) {
			$break->parentNode->replaceChild($document->createTextNode("\n"),$break);
		}
		return $document->textContent;
	}

	/** Ведущие, промежуточные и хвостовые архивные записи, включая повтор последней ОС. */
	public function testMixedListAndDuplicates()
	{
		$a=new Comps(['id'=>1,'name'=>'A','archived'=>0]);
		$b=new Comps(['id'=>2,'name'=>'B','archived'=>0]);
		$old=new Comps(['id'=>3,'name'=>'OLD','archived'=>1]);
		$config=['models'=>[$old,$a,$old,$b,$old,$b],'title'=>false,'card'=>false,'glue'=>', '];
		foreach ([false,true] as $show) {
			$html=ListObjectsWidget::widget($config+['show_archived'=>$show]);
			$this->assertSame($show?'OLD, A, B':'A, B',$this->visibleText($html));
			$html=ListObjectsWidget::widget($config+['show_archived'=>$show,'unique'=>false]);
			$this->assertSame($show?'OLD, A, OLD, B, OLD, B':'A, B, B',$this->visibleText($html));
		}
	}

	/** Скобки, знак перехода и переносы исчезают вместе со всеми архивными узлами. */
	public function testDecoratedList()
	{
		$old=new Comps(['id'=>1,'name'=>'OLD','archived'=>1]);
		$config=['models'=>[$old,$old],'unique'=>false,'title'=>false,'card'=>false,'glue'=>'<br />',
			'template'=>'-&gt; ({items})','itemRenderer'=>static fn($model)=>$model->name];
		$this->assertSame('',$this->visibleText(ListObjectsWidget::widget($config+['show_archived'=>false])));
		$this->assertSame("-> (OLD\nOLD)",$this->visibleText(ListObjectsWidget::widget($config+['show_archived'=>true])));
		$this->assertSame('',ListObjectsWidget::inline([],template:'({items})'));
	}

	/** Колонка реестра IP выводит две архивные ОС и одну действующую с учётом режима страницы. */
	public function testIpRegistryColumn()
	{
		$old=new Comps(['id'=>1,'name'=>'OLD','archived'=>1]);
		$other=new Comps(['id'=>2,'name'=>'OTHER','archived'=>1]);
		$live=new Comps(['id'=>3,'name'=>'CHL-GW','archived'=>0]);
		$ip=new \app\models\NetIps();
		$ip->populateRelation('comps',[$old,$other,$live]);
		$ip->populateRelation('techs',[]);
		$ip->populateRelation('users',[]);
		$columns=require Yii::getAlias('@app/views/net-ips/columns.php');
		$request=Yii::$app->request;
		$previous=$request->getQueryParams();
		try {
			foreach ([0,1] as $show) {
				$request->setQueryParams(['showArchived'=>$show]+$previous);
				$html=$columns['attached']['value']($ip);
				// Каждый объект занимает отдельный элемент. Переносы задаёт режим колонки.
				$this->assertSame(3,substr_count($html,'grid-list-item'));
				$this->assertSame($show?'OLD OTHER CHL-GW':'CHL-GW',trim($this->visibleText($html)));
			}
		} finally {
			$request->setQueryParams($previous);
		}
	}
}
