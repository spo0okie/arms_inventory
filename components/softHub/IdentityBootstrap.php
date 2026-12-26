<?php

namespace app\components\softHub;

use app\console\commands\SyncController;
use app\models\{Manufacturers, ManufacturersDict, Soft};
use Yii;
use yii\base\{BootstrapInterface, Event};
use yii\db\ActiveRecord;

/** Новые локальные объекты после инициализации получают собственный UUID. */
final class IdentityBootstrap implements BootstrapInterface
{
	/** Подписка без чтения БД при старте приложения. */
	public function bootstrap($app): void
	{
		foreach ([Soft::class, Manufacturers::class] as $class) {
			Event::off($class, ActiveRecord::EVENT_AFTER_INSERT, [self::class,'inserted']);
			Event::on($class, ActiveRecord::EVENT_AFTER_INSERT, [self::class,'inserted']);
			Event::off($class, ActiveRecord::EVENT_BEFORE_UPDATE, [self::class,'protect']);
			Event::on($class, ActiveRecord::EVENT_BEFORE_UPDATE, [self::class,'protect']);
		}
		foreach ([ActiveRecord::EVENT_BEFORE_UPDATE, ActiveRecord::EVENT_BEFORE_DELETE] as $name) {
			Event::off(ManufacturersDict::class,$name,[self::class,'protectWord']);
			Event::on(ManufacturersDict::class,$name,[self::class,'protectWord']);
		}
	}

	/** Местные слова разрешены, принятые варианты издателей остаются привязаны к исходному вендору. */
	public static function protectWord(\yii\base\ModelEvent $event): void
	{
		$model = $event->sender;
		$db = $model::getDb();
		if (!$db->schema->getTableSchema('soft_hub_installations')) return;
		$site = Identity::installation($db);
		if (!$site || !$site['revision'] || $site['uuid']===$site['hub_uuid']) return;
		if ($event->name===ActiveRecord::EVENT_BEFORE_UPDATE && !$model->getDirtyAttributes(['word','manufacturers_id'])) return;
		$word = mb_strtolower($model->getOldAttribute('word'));
		foreach (Pull::baseline($db)['manufacturers_dict'] as $entry) {
			if (mb_strtolower($entry['word']) !== $word) continue;
			$model->addError('word','Издатель принадлежит хабу.');
			$event->isValid = false;
			return;
		}
	}

	/** Разрешить локальные поля, но не запись в общие определения через обычную форму или REST. */
	public static function protect(\yii\base\ModelEvent $event): void
	{
		$model = $event->sender;
		$db = $model::getDb();
		$table = $model instanceof Soft ? 'soft' : 'manufacturers';
		$keys = Snapshot::FIELDS[$table];
		if ($table === 'soft') $keys[] = 'manufacturers_id';
		$dirty = $model->getDirtyAttributes($keys);
		$edges = $table === 'soft' ? ['parents_ids'=>['component_id','parent_id'],'components_ids'=>['parent_id','component_id']] : [];
		$edges = array_filter($edges,static fn($edge,$attr)=>$model->attributeLinkIsDirty($attr), ARRAY_FILTER_USE_BOTH);
		if ((!$dirty && !$edges) || !$db->schema->getTableSchema('soft_hub_installations')) return;
		$row = Identity::installation($db);
		if (!$row || $row['uuid'] === $row['hub_uuid'] || !$row['revision']) return;
		if (!(new \yii\db\Query())->from('soft_hub_bindings')->where([
			Identity::IDS[$table]=>$model->getOldPrimaryKey(),'owner_uuid'=>$row['hub_uuid'],
		])->exists($db)) return;
		foreach ($edges as $attr=>[$own,$other]) {
			$old = (new \yii\db\Query())->select($other)->from('soft_components')->where([$own=>$model->id])->column($db);
			$new = array_filter((array)$model->$attr);
			$changed = array_merge(array_diff($old,$new),array_diff($new,$old));
			if ($changed && (new \yii\db\Query())->from('soft_hub_bindings')->where([
				'owner_uuid'=>$row['hub_uuid'],'soft_id'=>$changed,
			])->exists($db)) {
				$model->addError($attr,'Связь двух эталонных карточек меняется на хабе.');
				$event->isValid = false;
			}
		}
		foreach ($dirty as $key=>$value) {
			$original = $model->getOldAttribute($key);
			if (str_replace("\r\n","\n",(string)$original) === str_replace("\r\n","\n",(string)$value)) {
				$model->$key = $original;
				continue;
			}
			$model->addError($key,'Поле принадлежит хабу. Отправьте предложение на ревью.');
			$event->isValid = false;
		}
	}

	/** Старый импорт без внешних ключей остаётся доступен для последующего разбора. */
	public static function inserted(Event $event): void
	{
		if (Yii::$app->controller instanceof SyncController) return;
		$model = $event->sender;
		$db = $model::getDb();
		if (!$db->schema->getTableSchema('soft_hub_installations')) return;
		$installation = Identity::installation($db);
		if (!$installation) return;
		Identity::bind($db, $model instanceof Soft ? 'soft' : 'manufacturers',
			$model->id, Identity::generate(), $installation['uuid']);
	}
}
