<?php

namespace app\controllers;

use app\components\softHub\{Candidates, Catalog, Identity, Merge};
use DomainException;
use Yii;
use yii\web\{BadRequestHttpException, ConflictHttpException, Response};

/** Решение об объединении доступно только администратору и только после просмотра. */
final class SoftHubController extends ArmsBaseController
{
	/** Эта страница обслуживает пары, а не CRUD одной карточки. */
	public function disabledActions(): array
	{
		return ['async-grid','item','item-by-name','ttip','view','validate','create','copy','update','delete','editable'];
	}

	/** Доступ к локальным связям и принятию решений. */
	public function accessMap(): array
	{
		return ['admin'=>['index','review']];
	}

	/** Включение публичного режима ARMS не открывает административную страницу. */
	public static function customizeAccessPermission(string $permission): string
	{
		return $permission;
	}

	/** Решение передаётся POST с CSRF. */
	public function behaviors(): array
	{
		$behaviors = parent::behaviors();
		$behaviors['verbs']['actions']['index'] = ['GET'];
		$behaviors['verbs']['actions']['review'] = ['GET','POST'];
		return $behaviors;
	}

	/** Ранжированный список по текущему справочнику, без записи решений и вызова ИИ. */
	public function actionIndex(): string
	{
		$data = Catalog::read(Yii::$app->db, static fn($db)=>[
			'installation'=>Identity::installation($db), 'pairs'=>(new Candidates($db))->pairs(),
		]);
		return $this->render('index', $data);
	}

	/** Предпросмотр обновляется при изменении атрибутов. Повторный запрос использует подпись показанного варианта. */
	public function actionReview(int $id, int $target): string|Response
	{
		$req = Yii::$app->request;
		$merge = new Merge(Yii::$app->db);
		$fields = $req->post('fields', []);
		$decision = $req->post('decision', 'preview');
		$reason = $req->post('reason', '');
		$hash = $req->post('hash', '');
		if (!is_array($fields) || !is_string($decision) || !is_string($reason) || !is_string($hash)) {
			throw new BadRequestHttpException('Некорректные данные решения.');
		}
		try {
			if ($req->isPost && $decision !== 'preview') {
				if ($req->post('confirm') !== '1') throw new BadRequestHttpException('Подтвердите проверку.');
				$merge->decide($id, $target, $fields, $hash, $decision, $reason, 'user:'.Yii::$app->user->id);
				Yii::$app->session->setFlash('success', $decision === 'merge' ? 'Карточки объединены.' : 'Записано решение о разных продуктах.');
				return $this->redirect(['index']);
			}
			$review = Catalog::read(Yii::$app->db, static fn()=>$merge->preview($id, $target, $fields));
		} catch (DomainException $error) {
			throw new ConflictHttpException($error->getMessage(), 0, $error);
		}
		return $this->render('review', compact('review','reason'));
	}

	/** На тестовом дампе гость не получает доступ к парам. */
	public function testIndex(): array
	{
		return [['name'=>'guest','response'=>401]];
	}

	/** Гость не видит данные паспорта и лицензий даже при известной паре PK. */
	public function testReview(): array
	{
		return [['name'=>'guest','GET'=>['id'=>9400,'target'=>9401],'response'=>401]];
	}
}
