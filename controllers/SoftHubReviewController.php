<?php

namespace app\controllers;

use app\components\llm\LlmClient;
use app\components\softHub\{Recognition,RecognitionWorker};
use DomainException;
use Throwable;
use Yii;
use yii\data\Pagination;
use yii\db\Query;
use yii\web\{BadRequestHttpException,ConflictHttpException,Response};

/** Подсказка для редактора и отдельная административная очередь исключений. */
final class SoftHubReviewController extends ArmsBaseController
{
	/** На этом маршруте нет CRUD карточек. */
	public function disabledActions(): array
	{
		return ['async-grid','item','item-by-name','ttip','view','validate','create','copy','update','delete','editable'];
	}

	/** Решения принимает только администратор. */
	public function accessMap(): array
	{
		return ['admin'=>['index','decide','suggest'],'edit'=>['suggest'],'edit-soft'=>['suggest']];
	}

	/** Открытый каталог не предоставляет анонимным посетителям доступ к расходованию токенов. */
	public static function customizeAccessPermission(string $permission): string
	{
		return $permission;
	}

	/** Подсказка и изменение статуса требуют POST с CSRF. */
	public function behaviors(): array
	{
		$behaviors = parent::behaviors();
		$behaviors['verbs']['actions'] += ['index'=>['GET'],'decide'=>['POST'],'suggest'=>['POST']];
		return $behaviors;
	}

	/** Прямой вызов. Ни постановки в очередь, ни сохранения полей модели. */
	public function actionSuggest(): array
	{
		Yii::$app->response->format = Response::FORMAT_JSON;
		Yii::$app->response->headers->set('Cache-Control','no-store');
		$post = Yii::$app->request->post();
		$name = $post['name'] ?? '';
		$manufacturer = filter_var($post['manufacturer'] ?? null,FILTER_VALIDATE_INT);
		$id = filter_var($post['id'] ?? 0,FILTER_VALIDATE_INT);
		if (!$manufacturer || $id === false || $id < 0 || !is_string($name)) return ['error'=>'Проверьте параметры карточки.'];
		if (!LlmClient::available()) return ['error'=>'Сервис ИИ не настроен.'];
		try {
			return (new Recognition(Yii::$app->db))->interactive($name,$manufacturer,$id);
		} catch (Throwable $e) {
			return ['error'=>RecognitionWorker::error($e)];
		}
	}

	/** Источник, версия, этап и причина решения. Отдаём только одну страницу очереди. */
	public function actionIndex(string $state = 'review'): string
	{
		if ($state !== '' && !isset(RecognitionWorker::STATES[$state])) throw new BadRequestHttpException('Неизвестный статус.');
		$query = (new Query())->from('soft_hub_jobs')->andFilterWhere(['state'=>$state]);
		$pages = new Pagination(['totalCount'=>(int)$query->count(),'pageSize'=>20]);
		$jobs = $query->orderBy('updated_at DESC, job_hash')->offset($pages->offset)->limit($pages->limit)->all();
		return $this->render('index', compact('state','pages','jobs'));
	}

	/** Фиксирует решение с автором, причиной и версией проверенного результата. */
	public function actionDecide(): Response
	{
		$post = Yii::$app->request->post();
		foreach (['job_hash','action','reason','version'] as $field) {
			if (!is_string($post[$field] ?? null)) throw new BadRequestHttpException('Неполные данные решения.');
		}
		try {
			(new RecognitionWorker(Yii::$app->db))->decide($post['job_hash'], (int)$post['version'],
				$post['action'], 'user:'.Yii::$app->user->id, $post['reason']);
		} catch (DomainException $e) {
			throw new ConflictHttpException($e->getMessage(),0,$e);
		}
		Yii::$app->session->setFlash('success','Решение сохранено.');
		return $this->redirect(['index']);
	}

	/** Гость не видит наблюдения. */
	public function testIndex(): array
	{
		return [['name'=>'guest','response'=>401]];
	}

	/** У неавторизованной проверки нет расходов на генерацию. */
	public function testSuggest(): array
	{
		return [['name'=>'guest','POST'=>['name'=>'DemoLab','manufacturer'=>9400],'response'=>401]];
	}

	/** Запрет ревью без полномочий. */
	public function testDecide(): array
	{
		return [['name'=>'guest','POST'=>['action'=>'approve'],'response'=>401]];
	}
}
