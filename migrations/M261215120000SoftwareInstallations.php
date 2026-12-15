<?php

namespace app\migrations;

use app\migrations\arms\ArmsMigration;
use app\models\links\TagsLinks;
use app\models\{Comps, SoftHits, SwList};
use yii\db\Query;

/** Переход от одной связи ОС с продуктом к отдельным обнаруженным версиям. */
class M261215120000SoftwareInstallations extends ArmsMigration
{
	/** Пересканирует доступные отпечатки, сохраняя известные версии при отсутствии отпечатка. */
	public function up()
	{
		// DDL в MySQL фиксируется отдельно. После прерывания можно повторить миграцию.
		$table = $this->db->schema->getTableSchema('soft_hits', true);
		if (!$table->getColumn('version')) {
			$this->addColumn('soft_hits','version',$this->string(512)->append('COLLATE utf8mb4_bin')->notNull()->defaultValue(''));
		}
		$this->db->schema->refreshTableSchema('soft_hits');
		$known = (new Query())->select('comp_id')->from('soft_hits');
		$hosts = Comps::find()->select(['id','raw_soft'])
			->where(['or',['id'=>$known],['not',['raw_soft'=>null]]])->orderBy('id');
		$rescan = [];
		foreach ($hosts->each(25) as $comp) {
			if (trim((string)$comp->raw_soft) !== '' && SwList::decodeRaw($comp->raw_soft) !== null) {
				$rescan[] = $comp->id;
				continue;
			}
			// Без отпечатка нельзя подтвердить паспортные записи. Сохраняем старые данные с версиями.
			$this->db->transaction(function () use ($comp) {
				foreach (SoftHits::findAll(['comp_id'=>$comp->id,'version'=>'']) as $row) {
					$packages = json_decode($row->hits ?? '',true)['packages'] ?? [];
					$versions = array_unique(array_column($packages,'version'));
					if (!$versions) {
						if (in_array($row->soft_id,$comp->soft_ids)) SoftHits::removeInstallations(['id'=>$row->id]);
						continue;
					}
					$this->update('soft_hits',['version'=>array_shift($versions)],['id'=>$row->id]);
					foreach ($versions as $version) {
						$this->insert('soft_hits',['comp_id'=>$comp->id,'soft_id'=>$row->soft_id,'version'=>$version,'hits'=>$row->hits]);
					}
				}
				SoftHits::retag(['h.comp_id'=>$comp->id]);
			});
		}
		// Сначала извлекаем версии из старого JSON без отпечатка. Объединять такие строки
		// раньше нельзя: две записи с пустой version могут содержать разные версии.
		$this->mergeDuplicates();
		// syncForComp индексирует прежние установки по продукту и версии и ожидает уникальные ключи.
		foreach (array_chunk($rescan, 25) as $ids) {
			foreach (Comps::find()->where(['id'=>$ids])->orderBy('id')->all() as $comp) {
				SoftHits::syncForComp($comp);
			}
		}
		$indexes = $this->db->createCommand('SHOW INDEX FROM soft_hits')->queryAll();
		$names = array_column($indexes,'Key_name');
		if (!in_array('uq-hit-version',$names)) $this->createIndex('uq-hit-version','soft_hits',['comp_id','soft_id','version'],true);
		if (!in_array('idx-product-version',$names)) $this->createIndex('idx-product-version','soft_hits',['soft_id','version']);
	}

	/** Оставляет один ID на ключ индекса, в том числе у ОС без отпечатка и осиротевших строк. */
	private function mergeDuplicates(): void
	{
		$key = ['comp_id','soft_id','version'];
		$groups = (new Query())->select($key)->from('soft_hits')->groupBy($key)->having('COUNT(*) > 1');
		foreach ($groups->each(100, $this->db) as $group) {
			$this->db->transaction(function () use ($group) {
				// Предпочитаем строку с диагностикой, затем самый ранний ID.
				$ids = (new Query())->select('id')->from('soft_hits')->where($group)
					->orderBy('ISNULL(hits), id')->column($this->db);
				if (count($ids) < 2) return;
				$keep = array_shift($ids);
				// Назначения архивных тегов нельзя восстановить пересчётом правил.
				$links = TagsLinks::find()->where(['model_class'=>SoftHits::class,'model_id'=>$ids])
					->orderBy('id')->all();
				foreach ($links as $link) {
					$target = ['model_class'=>SoftHits::class,'model_id'=>$keep,'tag_id'=>$link->tag_id];
					if (!TagsLinks::find()->where($target)->exists()) {
						TagsLinks::updateAll(['model_id'=>$keep], ['id'=>$link->id]);
					}
				}
				SoftHits::removeInstallations(['id'=>$ids]);
			});
		}
	}

	/** Старые данные распознавания можно восстановить только из резервной копии. */
	public function down()
	{
		return false;
	}
}
