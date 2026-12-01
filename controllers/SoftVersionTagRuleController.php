<?php

namespace app\controllers;

use app\models\base\ArmsModel;
use app\models\Soft;
use app\models\SoftVersionTagRule;
use Yii;
use yii\web\NotFoundHttpException;
use yii\data\ActiveDataProvider;

/** Управляет правилами тегирования установок ПО. */
class SoftVersionTagRuleController extends ArmsBaseController
{
	public $modelClass = SoftVersionTagRule::class;

	/** Список доступен пользователям с правом просмотра ПО. */
	public function accessMap()
	{
		return [
			self::PERM_EDIT=>['create','update','delete'],
			self::PERM_VIEW=>['index'],
			self::PERM_VIEW.'-soft'=>['index'],
		];
	}

	/** Отключает служебные действия базового контроллера. */
	public function disabledActions()
	{
		return ['view','item','item-by-name','ttip','search','async-grid',
			'copy','validate','unlink','editable'];
	}

	/** Сохранение формы доступно по POST, удаление ограничено базовым контроллером. */
	public function behaviors()
	{
		$behaviors = parent::behaviors();
		$behaviors['verbs']['actions']['create'] = $behaviors['verbs']['actions']['update'] = ['GET','POST'];
		return $behaviors;
	}

	/** Открывает форму нового правила и подставляет продукт из карточки ПО. */
	public function actionCreate(?int $softId=null)
	{
		if ($softId !== null && !Soft::find()->where(['id'=>$softId])->exists()) {
			throw new NotFoundHttpException('ПО не найдено.');
		}
		return $this->editRule(new SoftVersionTagRule(['soft_ids'=>$softId === null ? [] : [$softId]]), $softId, null);
	}

	/** Редактирует правило, открытое из списка или карточки. */
	public function actionUpdate(int $id, ?int $softId=null, ?int $tagId=null)
	{
		return $this->editRule($this->findRule($id, $softId, $tagId), $softId, $tagId);
	}

	/** Удаляет правило со всеми привязками и возвращает в исходный список. */
	public function actionDelete(int $id, ?int $softId=null, ?int $tagId=null)
	{
		$this->findRule($id, $softId, $tagId)->delete();
		return $this->redirect($this->returnRoute($softId, $tagId));
	}

	/** Проверяет принадлежность правила карточке до изменения привязок. */
	private function findRule(int $id, ?int $softId, ?int $tagId): SoftVersionTagRule
	{
		$query = $softId === null ? SoftVersionTagRule::find() : SoftVersionTagRule::findForSoft($softId);
		return $query->andWhere(['id'=>$id])->andFilterWhere(['tag_id'=>$tagId])->one()
			?? throw new NotFoundHttpException('Правило не найдено.');
	}

	/** Обрабатывает отправку общей формы создания и редактирования. */
	private function editRule(SoftVersionTagRule $rule, ?int $softId, ?int $tagId)
	{
		$returnUrl = $this->returnRoute($softId, $tagId);
		if (Yii::$app->request->isPost) {
			$rule->loadForm(Yii::$app->request->post());
			if ($rule->save()) return $this->redirect($returnUrl);
		}
		return $this->render('_form', compact('rule','returnUrl'));
	}

	/** Возвращает маршрут списка, из которого открыли правило. */
	private function returnRoute(?int $softId, ?int $tagId): array
	{
		if ($softId !== null) return ['/soft/view','id'=>$softId,'tab'=>'version-rules'];
		if ($tagId !== null) return ['/tags/view','id'=>$tagId,'tab'=>'version-rules'];
		return ['index'];
	}

	/** Готовит POST с группировкой условий, используемой редактором правил. */
	protected function formPost(ArmsModel $model): array
	{
		return [
			'soft_ids'=>$model->soft_ids, 'tag_id'=>$model->tag_id, 'format'=>$model->format,
			'conditions'=>[$model->format=>$model->getConditionsArray()],
		];
	}

	/** Проверяет ограничение HTTP-метода и успешное удаление. */
	public function testDelete(): array
	{
		$scenarios = parent::testDelete();
		return array_merge([['name'=>'get-not-allowed','GET'=>$scenarios[0]['GET'],'response'=>405]], $scenarios);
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
