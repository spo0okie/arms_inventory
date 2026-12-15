<?php

namespace app\models\traits;

use app\models\links\TagsLinks;
use app\models\Tags;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * Прямые и наследуемые теги моделей с иерархией по parent_id.
 * Для редактирования назначений загрузчиком tags_ids служит directTags.
 */
trait TaggableTrait
{
	/**
	 * Нам нужно предварительно отфильтровать наш junction table чтобы остались только записи по текущему классу
	 * @return ActiveQuery
	 */
	public function getTagLinks()
	{
		return $this->hasMany(TagsLinks::class, ['model_id' => 'id'])
			->onCondition(['tags_links.model_class' => static::class]);
	}
	
	/**
	 * Возвращает теги, назначенные непосредственно объекту.
	 */
	public function getDirectTags(): ActiveQuery
	{
		return $this->hasMany(Tags::class, ['id' => 'tag_id'])
			->via('tagLinks');
	}

	/** Пары объекта и тега с учётом всех предков для вывода и фильтрации. */
	public static function effectiveTagLinks(): Query
	{
		$assigned = (new Query())
			->select(['link.model_id', 'link.tag_id', 'tag.inheritable'])
			->from(['link' => TagsLinks::tableName()])
			->innerJoin(['tag' => Tags::tableName()], 'tag.id = link.tag_id')
			->where(['link.model_class' => static::class]);

		$inherited = (new Query())
			->select(['child.id', 'parent_tag.tag_id', 'parent_tag.inheritable'])
			->from(['child' => static::tableName()])
			->innerJoin(['parent_tag' => 'hierarchy_tags'], 'parent_tag.model_id = child.parent_id')
			->where(['parent_tag.inheritable' => 1]);

		// UNION удаляет повторные назначения и останавливает обход циклических связей.
		return (new Query())
			->select(['model_id', 'tag_id'])
			->from('hierarchy_tags')
			->withQuery($assigned->union($inherited), 'hierarchy_tags', true);
	}

	/** Возвращает собственные теги и наследуемые теги всех предков. */
	public function getTags(): ActiveQuery
	{
		$links = static::effectiveTagLinks();
		return $this->hasMany(Tags::class, ['id' => 'tag_id'])
			->viaTable('effective_tag_links', ['model_id' => 'id'],
				static fn (ActiveQuery $query) => $query->from(['effective_tag_links' => $links]));
	}
}
