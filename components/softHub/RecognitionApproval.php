<?php

namespace app\components\softHub;

use app\models\{Manufacturers, ManufacturersDict, Soft};
use DomainException;
use yii\db\{Connection, Query};

/** Применение уже проверенного JSON. Никогда не выполняет запросы к модели. */
final class RecognitionApproval
{
	/** На подключённом клиенте правки отправляют как предложения. */
	public static function owner(Connection $db): array
	{
		$owner = Identity::installation($db);
		if (!$owner || ($owner['hub_uuid'] && $owner['hub_uuid'] !== $owner['uuid'])
			|| (new Query())->from('soft_hub_imports')->where(['accepted_at'=>null])->exists($db)) {
			throw new DomainException('Нужен собственный справочник без незавершённого импорта.');
		}
		return $owner;
	}

	/** Перепроверяет актуальность, допустимость и все затронутые совпадения под блокировкой справочника. */
	public static function apply(Connection $db, WriteGuard $guard, array $context, array $result, bool $manual): string
	{
		$owner = self::owner($db);
		$name = $context['name'];
		$publisher = $context['publisher'];
		$current = (new Recognition($db))->context($name, $publisher, $context['versions']);
		if ($current['signature'] !== $context['signature']) {
			throw new DomainException('Кандидаты изменились. Нужно повторить подбор.');
		}
		$result = Recognition::validate($result, $current['candidates']);
		$fields = Recognition::fields($result);
		if ($fields['items'] !== Recognition::exact($name)) {
			throw new DomainException('Для автозаписи разрешена только точная маска исходного имени. Измените правило вручную в карточке.');
		}
		$attributes = $result['attributes'];
		$vendor = Manufacturers::findOne(['name'=>$attributes['manufacturer']]);
		$word = $publisher !== '' ? ManufacturersDict::findOne(['word'=>$publisher]) : null;
		$addWord = $publisher !== '' && !$word;
		$create = $result['action'] === 'create';
		$card = new Soft();
		if (!$create) {
			$id = (new Query())->select('soft_id')->from('soft_hub_bindings')
				->where(['uuid'=>$result['candidate_uuid'],'owner_uuid'=>$owner['uuid']])->scalar($db);
			$card = $id ? Soft::findOne($id) : null;
			if (!$card) throw new DomainException('Указанная карточка не принадлежит этой инсталляции.');
		}
		$structural = !$vendor || !$word || $vendor->id != $word->manufacturers_id
			|| (!$create && ($card->descr !== $attributes['descr'] || $card->manufacturers_id != $vendor->id));
		if (!$manual && ($result['review'] || $structural || ($create && $current['candidates']))) {
			throw new DomainException('Требуется проверка администратора. См. производителя, возможные дубли и обоснование модели.');
		}
		if ($word && $vendor?->id != $word->manufacturers_id) {
			throw new DomainException('Издатель уже связан с другим производителем. Проверьте словарь отдельно.');
		}
		$targets = [];
		RecognitionCheck::reset();
		foreach ($context['versions'] as $version) {
			$target = compact('name','publisher','version');
			if (Observations::known($target)) throw new DomainException('Отпечаток уже распознан. Обновите результаты подбора.');
			$targets[] = $target;
		}
		$masks = [$fields['items']];
		if (!$create && $structural) $masks = [...$masks, ...explode("\n", (string)$card->items), ...explode("\n", (string)$card->additional)];
		$check = RecognitionCheck::capture($db, $masks, $targets, $addWord ? $publisher : null);
		if (!$vendor) {
			$vendor = new Manufacturers(['name'=>$attributes['manufacturer']]);
			if (!$vendor->save()) throw new DomainException('Не удалось создать производителя.');
		}
		if ($addWord) {
			$alias = new ManufacturersDict(['word'=>$publisher, 'manufacturers_id'=>$vendor->id]);
			if (!$alias->save()) throw new DomainException('Нельзя добавить издателя в словарь.');
		}
		$card->manufacturers_id = $vendor->id;
		$card->descr = $attributes['descr'];
		if ($create) {
			$card->setAttributes($fields);
		} else {
			// Дополнение не подменяет ранее заполненные описания, ссылки или дополнительные маски.
			if (!in_array($fields['items'], explode("\n",(string)$card->items), true)) {
				$card->items = trim($card->items."\n".$fields['items']);
			}
			foreach (['comment','notepad','links'] as $field) {
				if (trim((string)$card->$field) === '') $card->$field = $fields[$field];
			}
		}
		$disable = Soft::$disable_rescan;
		try {
			Soft::$disable_rescan = true;
			// Полная валидация *_ids через EachValidator повторно присваивает связи LinkerBehavior.
			// Даже при неизменном наборе это удаляло и создавало заново строки MyISAM.
			$attributes = $create ? null : ['manufacturers_id','descr','items','comment','notepad','links','updated_at','updated_by'];
			if (!$card->save(true,$attributes)) throw new DomainException('Карточка не прошла проверку ARMS. Проверьте название и дубли.');
		} finally {
			Soft::$disable_rescan = $disable;
		}
		$guard->enqueue($check->verify($card->id));
		$uuid = (new Query())->select('uuid')->from('soft_hub_bindings')
			->where(['soft_id'=>$card->id,'owner_uuid'=>$owner['uuid']])->scalar($db);
		if (!$uuid) throw new DomainException('Карточка не получила UUID инсталляции.');
		return $uuid;
	}
}
