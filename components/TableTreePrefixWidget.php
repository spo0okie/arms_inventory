<?php
namespace app\components;

use yii\base\Widget;
use yii\helpers\Html;

/** Линии и отступ имени узла в табличном дереве. */
class TableTreePrefixWidget extends Widget
{
	public string $prefix='';
	public bool $children=false;
	public string $content='';

	/**
	 * Оборачивает готовое имя только в строках дерева. Плоский список использует тот же вывод.
	 * @param callable $render Возвращает HTML имени с настройками конкретной модели.
	 * @param bool $connectChildren В дереве сервисов линия к потомкам начинается в строке родителя.
	 */
	public static function nameColumn(callable $render,bool $connectChildren=false): array
	{
		$hasChildren=static fn($row)=>$connectChildren && !empty($row->treeChildren);
		return [
			'value'=>static function($row) use ($render,$hasChildren) {
				$name=$render($row);
				if (!$row->treeDepth && !$hasChildren($row)) return $name;
				return self::widget([
					'prefix'=>$row->treePrefix,
					'children'=>$hasChildren($row),
					'content'=>$name,
				]);
			},
			'contentOptions'=>static fn($row)=>['class'=>'name_col '.($row->treeDepth || $hasChildren($row)
				? 'tree-col p-0 overflow-hidden position-relative' : '')],
		];
	}

	/** Последняя ветвь заканчивается на уровне горизонтальной линии. Остальные тянутся на всю ячейку. */
	private function treeItem(int $pos,string $content='',bool $last=false): string
	{
		return Html::tag('span',$content,[
			'class'=>'table-tree-prefix',
			'style'=>'left:'.($pos*15).'px'.($last?';height:9px':''),
		]);
	}

	/** Первый символ описывает уровень корня и не занимает места перед именем. */
	public function run(): string
	{
		if (!$this->prefix) return $this->content;

		$vertical=Html::tag('span','',['class'=>'table-tree-v-line']);
		$horizontal=Html::tag('span','',['class'=>'table-tree-h-line']);
		$output='';
		$pos=0;
		foreach (mb_str_split(mb_substr($this->prefix,1)) as $symbol) {
			$lines=match ($symbol) {
				'│'=>$vertical,
				'├','└'=>$vertical.$horizontal,
				default=>'',
			};
			$output.=$this->treeItem($pos++,$lines,$symbol==='└');
		}
		if ($this->children) {
			$output.=$this->treeItem($pos,Html::tag('span','',['class'=>'table-tree-v-line','style'=>'top:20px']));
		}
		return $output.Html::tag('span',$this->content,['style'=>'padding-left:'.($pos*15).'px']);
	}
}
