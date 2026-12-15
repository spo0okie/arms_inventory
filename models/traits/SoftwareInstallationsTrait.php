<?php

namespace app\models\traits;

use app\models\{Comps, SoftHits, SoftVersionTagRule, Tags};
use app\models\links\TagsLinks;
use Yii;
use yii\db\{ActiveQuery, Query};

/** Сохранение установок и автоматических назначений тегов модели SoftHits. */
trait SoftwareInstallationsTrait
{
	/** Прямые назначения, включая архивные. Иерархии у установок нет. */
	public function getTags(): ActiveQuery
	{
		return $this->hasMany(Tags::class, ['id'=>'tag_id'])
			->viaTable('tags_links', ['model_id'=>'id'],
				static fn($query) => $query->andWhere(['model_class'=>SoftHits::class]));
	}

	/** Общая выборка для карточек ОС, продукта, тега и фильтра списка ОС. */
	public static function taggedQuery(): Query
	{
		return (new Query())->from(['h'=>'soft_hits'])
			->innerJoin(['l'=>'tags_links'], 'l.model_id=h.id')
			->innerJoin(['t'=>'tags'], 't.id=l.tag_id')
			->where(['l.model_class'=>SoftHits::class, 't.archived'=>0]);
	}

	/** Синхронизирует обнаружения одной ОС, сохраняя ID неизменившихся версий. */
	public static function syncForComp(Comps $comp): void
	{
		$db = Yii::$app->db;
		$db->transaction(static function () use ($db, $comp) {
			$db->createCommand('SELECT id FROM comps WHERE id=:id FOR UPDATE', [':id'=>$comp->id])->queryScalar();
			$previous = [];
			foreach (self::find()->where(['comp_id'=>$comp->id])->asArray()->all() as $row) {
				$previous[$row['soft_id']][$row['version']] = $row;
			}
			$insert = [];
			foreach ($comp->swList->items as $softId=>$item) {
				// Паспорт сам по себе не подтверждает наличие продукта на ОС.
				if (!$item['found']) continue;
				$packages = $item['packages'] ?? [];
				$versions = array_unique(array_column($packages, 'version')) ?: [''];
				foreach ($versions as $version) {
					if (mb_strlen($version)>512) throw new \LengthException('Слишком длинная версия ПО '.$softId);
					// Оставляем совпавшие regexp и строки пакетов этой версии для диагностики.
					$matches = $item['hit']->hit_items;
					if ($version !== '') {
						$names = array_column(array_filter($packages, static fn($p)=>$p['version']===$version), 'package');
						$matches = array_filter($matches, static fn($hit)=>in_array($hit['string'], $names, true));
					}
					$hits = json_encode(array_values($matches), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
					$old = $previous[$softId][$version] ?? null;
					if (!$old) {
						$insert[] = [$comp->id,$softId,$version,$hits];
					} elseif ($old['hits'] !== $hits) {
						self::updateAll(['hits'=>$hits], ['id'=>$old['id']]);
					}
					unset($previous[$softId][$version]);
				}
			}
			$obsolete = [];
			foreach ($previous as $rows) array_push($obsolete, ...array_column($rows,'id'));
			if ($obsolete) self::removeInstallations(['id'=>$obsolete]);
			if ($insert) $db->createCommand()->batchInsert('soft_hits',['comp_id','soft_id','version','hits'],$insert)->execute();
			self::retag(['h.comp_id'=>$comp->id]);
		});
	}

	/** Удаляет и архивные назначения при исчезновении самого объекта. */
	public static function removeInstallations(array $condition): void
	{
		Yii::$app->db->transaction(static function () use ($condition) {
			$links = ['model_class'=>SoftHits::class, 'model_id'=>self::find()->select('id')->where($condition)];
			$tags = TagsLinks::find()->select('tag_id')->distinct()->where($links)->column();
			TagsLinks::deleteAll($links);
			self::deleteAll($condition);
			self::refreshUsage($tags);
		});
	}

	/** Синхронизирует только действующие теги, не меняя ручных решений и архивных назначений. */
	public static function retag(array $condition): void
	{
		Yii::$app->db->transaction(static function ($db) use ($condition) {
			$changed = [];
			$last = 0;
			do {
				// Идём по первичному ключу без OFFSET и блокируем обрабатываемые установки.
				$query = (new Query())->from(['h'=>'soft_hits'])->innerJoin(['c'=>'comps'],'c.id=h.comp_id')
					->select(['h.id','h.soft_id','h.version','c.os'])->where($condition)
					->andWhere(['>','h.id',$last])->orderBy('h.id')->limit(500);
				$command = $query->createCommand($db);
				$rows = $db->createCommand($command->sql.' FOR UPDATE', $command->params)->queryAll();
				if (!$rows) break;
				$last = end($rows)['id'];
				$products = array_unique(array_column($rows,'soft_id'));
				$links = (new Query())->from(SoftVersionTagRule::PRODUCTS_TABLE)->where(['soft_id'=>$products])->all();
				$rules = $links ? SoftVersionTagRule::find()->where(['id'=>array_column($links,'rule_id')])
					->with('tag')->indexBy('id')->all() : [];
				$byProduct = [];
				foreach ($links as $link) {
					$rule = $rules[$link['rule_id']] ?? null;
					if ($rule?->tag && !$rule->tag->archived) $byProduct[$link['soft_id']][] = $rule;
				}
				// Архивные назначения не входят ни в проверку, ни в список удаления.
				$current = [];
				foreach (self::taggedQuery()->select(['l.id','l.model_id','l.tag_id'])
					->andWhere(['h.id'=>array_column($rows,'id')])->all() as $link) {
					$current[$link['model_id']][$link['tag_id']] = $link['id'];
				}
				$add = $remove = [];
				foreach ($rows as $row) {
					$required = [];
					if ($row['version'] !== '') {
						foreach ($byProduct[$row['soft_id']] ?? [] as $rule) {
							if ($rule->matches($row['version'], $row['os'] ?? '')) $required[$rule->tag_id] = true;
						}
					}
					$old = $current[$row['id']] ?? [];
					foreach (array_diff_key($required,$old) as $tagId=>$_) {
						$add[] = [$tagId,SoftHits::class,$row['id']];
						$changed[$tagId] = true;
					}
					foreach (array_diff_key($old,$required) as $tagId=>$linkId) {
						$remove[] = $linkId;
						$changed[$tagId] = true;
					}
				}
				if ($remove) TagsLinks::deleteAll(['id'=>$remove]);
				if ($add) $db->createCommand()->batchInsert('tags_links',['tag_id','model_class','model_id'],$add)->execute();
			} while (count($rows)===500);
			self::refreshUsage(array_keys($changed));
		});
	}

	/** Пересчитывает счётчики затронутых тегов одним запросом без сохранения карточек. */
	private static function refreshUsage(array $ids): void
	{
		if ($ids) Tags::updateAll(['usage_count'=>new \yii\db\Expression(
			'(SELECT COUNT(*) FROM tags_links WHERE tag_id=tags.id)'
		)], ['id'=>$ids]);
	}
}
