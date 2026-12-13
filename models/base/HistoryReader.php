<?php

namespace app\models\base;

use app\models\HistoryModel;
use app\models\Users;

/** Связанные объекты одного показа журнала. Экземпляр не разделяется между страницами. */
final class HistoryReader
{
	private array $records=[];
	private array $current=[];
	private array $authors=[];

	/**
	 * Подключает к одному чтению карточки или строки видимой колонки одного журнала.
	 * @param HistoryModel[] $rows
	 */
	public function prepare(array $rows,?string $attribute=null): void
	{
		foreach ($rows as $row) $row->journalReader=$this;
		if (!$rows || $attribute===null) return;

		$requests=[];
		foreach ($rows as $row) {
			foreach ($row->fetchLinkIds($attribute) as $id) $requests[$row->updated_at][$id]=$id;
		}
		if ($requests) $this->load(reset($rows)->attributeLinkClass($attribute),$requests);
	}

	/** Сначала ищем версии, затем запрашиваем только недостающие текущие объекты. */
	private function load(string $class,array $requests): void
	{
		// Соседняя колонка или вложенный шаблон могли уже прочитать часть ссылок.
		foreach ($requests as $date=>$ids) {
			$requests[$date]=array_diff_key($ids,$this->records[$class][$date]??[]);
			if (!$requests[$date]) unset($requests[$date]);
		}
		if (!$requests) return;
		$history=$class::instance()->getHistoryClass();
		$versions=$history ? $history::findOnTimestamps($requests) : [];
		$missing=[];
		foreach ($requests as $date=>$ids) {
			$missing+=array_diff_key($ids,$versions[$date]??[],$this->current[$class]??[]);
		}
		if ($missing) {
			$found=$class::find()->where(['id'=>$missing])->indexBy('id')->all();
			// Запоминаем и отсутствие объекта. Другие даты могут ссылаться на него же.
			foreach ($missing as $id) $this->current[$class][$id]=$found[$id]??null;
		}
		foreach ($requests as $date=>$ids) {
			foreach ($ids as $id) {
				$record=$versions[$date][$id]??$this->current[$class][$id]??null;
				if ($record instanceof HistoryModel) $record->journalReader=$this;
				$this->records[$class][$date][$id]=$record;
			}
		}
	}

	/**
	 * Читает недостающие ссылки карточки или вложенного шаблона на дату своей версии.
	 * @return (ArmsModel|null)[] Сохраняет ключи, порядок и повторения исходного списка.
	 */
	public function links(string $class,array $ids,?string $timestamp): array
	{
		if (!$ids) return [];
		$this->load($class,[$timestamp=>array_combine($ids,$ids)]);
		$records=$this->records[$class][$timestamp];
		return array_map(static fn($id)=>$records[$id],$ids);
	}

	/** Оставляем сравнение логина СУБД, в том числе при расхождении регистра. */
	public function author(string $login): ?Users
	{
		if (!array_key_exists($login,$this->authors)) {
			$this->authors[$login]=Users::find()->where(['Login'=>$login])->one();
		}
		return $this->authors[$login];
	}
}
