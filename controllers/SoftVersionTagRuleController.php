<?php

namespace app\controllers;

use app\models\SoftVersionTagRule;
use yii\data\ActiveDataProvider;

class SoftVersionTagRuleController extends ArmsBaseController
{
	public $modelClass = SoftVersionTagRule::class;

	/** Список доступен пользователям с правом просмотра ПО. */
	public function accessMap()
	{
		return [
			self::PERM_VIEW=>['index'],
			self::PERM_VIEW.'-soft'=>['index'],
		];
	}

	/** Правила редактируются через контроллер карточки ПО. */
	public function disabledActions()
	{
		return ['view','item','item-by-name','ttip','search','async-grid',
			'create','copy','update','delete','validate','unlink','editable'];
	}

	/** Отображает общий список правил тегирования версий. */
	public function actionIndex()
	{
		return $this->render('index', [
			'dataProvider'=>new ActiveDataProvider([
				'query'=>SoftVersionTagRule::find()->with(['soft.manufacturer','tag']),
				'sort'=>['defaultOrder'=>['id'=>SORT_ASC]],
			]),
		]);
	}
}
