<?php

namespace app\controllers;

use app\components\Forms\ArmsForm;
use app\models\Soft;
use app\models\SoftVersionTagRule;
use app\models\Tags;
use Yii;
use yii\web\NotFoundHttpException;
use yii\data\ActiveDataProvider;
use yii\helpers\Html;
use yii\web\Response;

/** Управляет правилами тегирования установок ПО. */
class SoftVersionTagRuleController extends ArmsBaseController
{
	public $modelClass = SoftVersionTagRule::class;

	/** Список доступен пользователям с правом просмотра ПО. */
	public function accessMap()
	{
		return [
			self::PERM_EDIT=>['create','update','delete','validate'],
			self::PERM_VIEW=>['index'],
			self::PERM_VIEW.'-soft'=>['index'],
		];
	}

	/** Отключает служебные действия базового контроллера. */
	public function disabledActions()
	{
		return ['view','item','item-by-name','ttip','search','async-grid',
			'copy','unlink','editable'];
	}

	/** Сохранение формы доступно по POST, удаление ограничено базовым контроллером. */
	public function behaviors()
	{
		$behaviors = parent::behaviors();
		$behaviors['verbs']['actions']['create'] = $behaviors['verbs']['actions']['update'] = ['GET','POST'];
		return $behaviors;
	}

	/** Открывает форму нового правила и подставляет продукт или тег из исходной карточки. */
	public function actionCreate(?int $softId=null, ?int $tagId=null)
	{
		if ($softId !== null && !Soft::find()->where(['id'=>$softId])->exists()) {
			throw new NotFoundHttpException('ПО не найдено.');
		}
		if ($tagId !== null && !Tags::find()->where(['id'=>$tagId])->exists()) {
			throw new NotFoundHttpException('Тег не найден.');
		}
		$returnUrl = $this->returnRoute($softId, $tagId);
		$rules = [new SoftVersionTagRule(['soft_ids'=>$softId === null ? [] : [$softId], 'tag_id'=>$tagId])];
		if (Yii::$app->request->isPost) {
			$post = Yii::$app->request->post();
			$rules = SoftVersionTagRule::fromCreateForm($post);
			// Кнопки изменения состава формы работают с черновиком до общего сохранения.
			if ($rules[0]->hasErrors()) {
				return $this->defaultRender('create', ['model'=>$rules[0], 'rules'=>$rules, 'returnUrl'=>$returnUrl]);
			}
			if (isset($post['addRule'])) {
				$copy = new SoftVersionTagRule();
				$last = end($rules);
				$copy->format = $last->format;
				$copy->conditions = $last->conditions;
				$rules[] = $copy;
			} elseif (isset($post['removeRule'])) {
				$index = filter_var($post['removeRule'], FILTER_VALIDATE_INT);
				if (count($rules) > 1 && $index !== false && isset($rules[$index])) {
					array_splice($rules, $index, 1);
				}
			} elseif (SoftVersionTagRule::saveGroup($rules)) {
				return $this->defaultReturn($returnUrl, $rules);
			}
		}
		return $this->defaultRender('create', ['model'=>$rules[0], 'rules'=>$rules, 'returnUrl'=>$returnUrl]);
	}

	/** Редактирует правило, открытое из списка или карточки. */
	public function actionUpdate(int $id, ?int $softId=null, ?int $tagId=null)
	{
		$rule = $this->findRule($id, $softId, $tagId);
		$returnUrl = $this->returnRoute($softId, $tagId);
		$post = Yii::$app->request->post();
		$rule->loadHistoryComment($post);
		if ($rule->load($post) && $rule->save()) {
			return $this->defaultReturn($returnUrl, [$rule]);
		}
		// У правила нет отдельной карточки. Удаление из формы сохраняет проверенный контекст возврата.
		return $this->defaultRender('update', [
			'model'=>$rule, 'returnUrl'=>$returnUrl,
			'deleteUrl'=>['/soft-version-tag-rule/delete','id'=>$id,'softId'=>$softId,'tagId'=>$tagId],
		]);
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

	/** Возвращает маршрут списка, из которого открыли правило. */
	private function returnRoute(?int $softId, ?int $tagId): array
	{
		if ($softId !== null) return ['/soft/view','id'=>$softId];
		if ($tagId !== null) return ['/tags/view','id'=>$tagId];
		return ['index'];
	}

	/** Связывает ошибки общих полей и каждой строки с полями ArmsForm. */
	public function actionValidate($id=null)
	{
		if ($id !== null) return parent::actionValidate($id);
		Yii::$app->response->format = Response::FORMAT_JSON;
		$post = Yii::$app->request->post();
		// Состав черновика можно менять, пока обязательные поля ещё пусты.
		if (isset($post['addRule']) || isset($post['removeRule'])) return [];
		$rules = SoftVersionTagRule::fromCreateForm($post);
		$errors = ArmsForm::prepareAttrPlaceholders($rules[0]);
		foreach ($rules as $index=>$rule) {
			$rule->scenario = SoftVersionTagRule::SCENARIO_VALIDATION;
			$rule->validate(null, false);
			foreach ($rule->getErrors() as $attribute=>$messages) {
				$field = in_array($attribute, ['format','conditions'], true) ? "[$index]$attribute" : $attribute;
				$errors[Html::getInputId($rule, $field)] = $messages;
			}
		}
		return $errors;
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
		// У правил нет поисковой модели. Для пустой страницы передаём модель явно.
		return $this->render('/layouts/index', [
			'model'=>new SoftVersionTagRule(),
			'dataProvider'=>new ActiveDataProvider([
				'query'=>SoftVersionTagRule::find()->with(['soft.manufacturer','tag']),
				'sort'=>['defaultOrder'=>['id'=>SORT_ASC]],
			]),
		]);
	}
}
