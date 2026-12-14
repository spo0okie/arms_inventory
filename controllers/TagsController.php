<?php

namespace app\controllers;

use app\generation\ModelFactory;
use app\models\Tags;
use app\models\Comps;
use app\models\SoftHits;
use app\models\SoftTagDecision;
use app\models\SoftVersionTagRule;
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

	/** Проверяет форму решения, сохранение и отказ для версии вне правила тега. */
	public function testDecision(): array
	{
		// Собственная установка не зависит от наполнения DEMO и других сценариев CRUD.
		$version = '1.2';
		$tag = ModelFactory::create(Tags::class, ['empty'=>true, 'overrides'=>[
			'archived'=>0, 'status_set'=>array_key_first(SoftTagDecision::SETS),
		]]);
		$hit = ModelFactory::create(SoftHits::class, ['empty'=>true, 'overrides'=>[
			'hits'=>json_encode(['packages'=>[['version'=>$version], ['version'=>'2.0']]], JSON_THROW_ON_ERROR),
		]]);
		ModelFactory::create(SoftVersionTagRule::class, ['overrides'=>[
			'tag_id'=>$tag->id, 'soft_ids'=>[$hit->soft_id], 'format'=>'numeric',
			'conditions'=>json_encode(['full'=>['op'=>'=', 'value'=>$version]], JSON_THROW_ON_ERROR),
		]]);
		$params = ['tagId'=>$tag->id, 'compId'=>$hit->comp_id, 'softId'=>$hit->soft_id, 'from'=>'comps'];
		return [
			['name'=>'form', 'GET'=>$params + ['version'=>$version]],
			['name'=>'save', 'GET'=>$params + ['version'=>$version],
				'POST'=>['SoftTagDecision'=>['status'=>'in_progress']], 'response'=>302],
			['name'=>'outside rule', 'GET'=>$params + ['version'=>'2.0'], 'response'=>404],
		];
	}
}
