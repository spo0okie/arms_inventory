<?php

namespace app\controllers;

use app\models\Tags;
use app\models\Comps;
use app\models\SoftTagDecision;
use app\models\TagsSearch;
use Yii;
use yii\web\NotFoundHttpException;

/**
 * TagsController реализует CRUD операции для модели Tags
 */
class TagsController extends ArmsBaseController
{
    /**
     * @var string Класс модели для CRUD операций
     */
    public $modelClass = Tags::class;

	/** Изменение решений доступно редакторам тегов. */
	public function accessMap()
	{
		$map = parent::accessMap();
		$map[self::PERM_EDIT][] = 'decision';
		$map[self::PERM_EDIT.'-tags'][] = 'decision';
		return $map;
	}

	/** Проверяет актуальность совпадения и сохраняет только статус и обоснование. */
	public function actionDecision(int $tagId, int $compId, int $softId, string $version, string $from='tags')
	{
		$tag = Tags::findOne($tagId);
		if (!isset(SoftTagDecision::SETS[$tag->status_set])) {
			throw new NotFoundHttpException('Для тега отключена обработка установок.');
		}
		$product = $tag->taggedInstallations($compId, $softId)[$compId][$softId] ?? null;
		if (!isset($product['versions'][$version])) {
			throw new NotFoundHttpException('Версия больше не соответствует правилу тега.');
		}
		$key = ['tag_id'=>$tagId, 'comp_id'=>$compId, 'soft_id'=>$softId, 'version'=>$version];
		$model = SoftTagDecision::findOne($key) ?? new SoftTagDecision($key + ['status'=>SoftTagDecision::DEFAULT_STATUS]);
		$returnUrl = match ($from) {
			'soft'=>['/soft/view','id'=>$softId],
			'comps'=>['/comps/view','id'=>$compId],
			default=>['/tags/view','id'=>$tagId],
		};
		if ($from === 'tags' && Yii::$app->request->get('pending') === '1') $returnUrl['pending'] = 1;
		if (Yii::$app->request->isPost && $model->load(Yii::$app->request->post())) {
			try {
				if ($model->save()) return $this->redirect($returnUrl);
			} catch (\yii\db\IntegrityException $error) {
				// Два оператора могли одновременно открыть ещё не обработанную установку.
				if (!$model->isNewRecord || !SoftTagDecision::findOne($key)) throw $error;
				$model->addError('status', 'Решение уже создано. Обновите страницу для просмотра.');
			}
		}
		return $this->render('decision', [
			'model'=>$model, 'tag'=>$tag, 'comp'=>Comps::findOne($compId),
			'product'=>$product['name'], 'returnUrl'=>$returnUrl,
		]);
	}
}
