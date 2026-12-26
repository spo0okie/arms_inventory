<?php

namespace app\controllers;

use app\components\softHub\{Catalog, Identity, Proposal, Snapshot};
use app\models\Soft;
use DomainException;
use Yii;
use yii\web\{BadRequestHttpException, ConflictHttpException, ForbiddenHttpException, NotFoundHttpException, Response};

/** Локальный черновик, явная отправка и разбор полученных предложений. */
final class SoftHubProposalController extends ArmsBaseController
{
	private const PAGE_SIZE = 20;

	public const FIELD_LABELS = [
		'descr'=>'Название', 'comment'=>'Описание', 'items'=>'Основные маски',
		'additional'=>'Дополнительные маски', 'links'=>'Ссылки',
	];

	/** На этих маршрутах нет стандартного редактирования карточки ПО. */
	public function disabledActions(): array
	{
		return ['async-grid','item','item-by-name','ttip','view','validate','copy','update','delete','editable'];
	}

	private static function client(): bool
	{
		$site = Identity::installation(Yii::$app->db);
		return $site && $site['revision'] && $site['hub_uuid'] && $site['hub_uuid'] !== $site['uuid'];
	}

	/** Решения принимает администратор хаба. Редакторы работают только на принятых клиентах. */
	public function accessMap(): array
	{
		$client = ['index','create','send'];
		return ['admin'=>[...$client,'decide'], 'edit'=>$client, 'edit-soft'=>$client];
	}

	/** Выключенный общий RBAC не отменяет проверку разрешений предложений. */
	public static function customizeAccessPermission(string $permission): string
	{
		return $permission;
	}

	/** Отправка и решение требуют POST с CSRF. */
	public function behaviors(): array
	{
		$behaviors = parent::behaviors();
		$behaviors['verbs']['actions'] += ['index'=>['GET'],'create'=>['GET','POST'],'send'=>['POST'],'decide'=>['POST']];
		foreach ($behaviors['access']['rules'] as &$rule) {
			if ($rule['permissions'] !== ['admin']) $rule['matchCallback'] = static fn()=>self::client();
		}
		unset($rule);
		return $behaviors;
	}

	/** Журнал или подробности одного предложения. */
	public function actionIndex(?string $id = null, int $page = 1): string
	{
		$db = Yii::$app->db;
		$site = Identity::installation($db);
		$hub = $site && $site['hub_uuid'] === $site['uuid'];
		if (!$hub && !self::client()) throw new ForbiddenHttpException('Нужен хаб или клиент, прошедший приёмку.');
		if ($page < 1 || $page > intdiv(PHP_INT_MAX, self::PAGE_SIZE)) throw new BadRequestHttpException('Неверный номер страницы.');
		$hasNext = false;
		try {
			if ($id !== null) {
				$rows = [Proposal::get($db, $id)];
			} else {
				$rows = Proposal::listing($db, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE + 1);
				$hasNext = count($rows) > self::PAGE_SIZE;
				if ($hasNext) array_pop($rows);
			}
		} catch (DomainException $error) {
			throw new NotFoundHttpException('Предложение не найдено.', 0, $error);
		}
		return $this->render('index', compact('hub','rows','id','page','hasNext'));
	}

	/** Предпросмотр всегда строится заново по данным сервера. Создание черновика не инициирует обмен. */
	public function actionCreate(?int $id = null, ?int $target = null): string|Response
	{
		if (!self::client()) throw new ForbiddenHttpException('Создавать предложения можно только у принятого клиента.');
		$db = Yii::$app->db;
		$request = Yii::$app->request;
		if (!$id) throw new BadRequestHttpException('Укажите карточку ПО.');
		$base = Soft::find()->select(Snapshot::FIELDS['soft'])->where(['id'=>$id])->asArray()->one($db);
		if (!$base) throw new NotFoundHttpException('Карточка не найдена.');
		$kind = $target !== null ? 'merge' : $request->post('kind','manual');
		$form = $target !== null ? [] : $request->post('Soft', []);
		if (!is_array($form) || ($target === null && !in_array($kind, ['manual','ai'], true))) {
			throw new BadRequestHttpException('Некорректные данные предложения.');
		}
		$fields = [];
		foreach (Snapshot::FIELDS['soft'] as $field) {
			if (!array_key_exists($field, $form)) continue;
			if (!is_string($form[$field])) throw new BadRequestHttpException('Ожидался текст.');
			$fields[$field] = $form[$field];
		}
		try {
			$preview = Proposal::prepare($db, $id, $target, $fields, $kind);
			if ($request->isPost && $request->post('stage') === 'draft') {
				$hash = $request->post('hash');
				if (!is_string($hash) || !hash_equals(Catalog::hash($preview), $hash)) {
					throw new DomainException('Предложение или базовая ревизия изменились. Повторите предпросмотр.');
				}
				if ($target === null && !$preview['fields']) throw new DomainException('Нет изменений для отправки.');
				$proposalId = Proposal::draft($db, $preview, 'user:'.Yii::$app->user->id);
				return $this->redirect(['index','id'=>$proposalId]);
			}
		} catch (DomainException $error) {
			throw new ConflictHttpException($error->getMessage(), 0, $error);
		}
		$values = $fields + $base;
		return $this->render('create', compact('id','target','values','preview'));
	}

	/** Первичная отправка и проверка статуса повторяют исходный ID. */
	public function actionSend(string $id): Response
	{
		if (!self::client()) throw new ForbiddenHttpException();
		try {
			Identity::check($id);
			Proposal::send(Yii::$app->db, $id);
		} catch (DomainException $error) {
			throw new ConflictHttpException($error->getMessage(), 0, $error);
		} catch (\RuntimeException $error) {
			Yii::$app->session->setFlash('error', 'Подтверждение хаба не получено. Повторите отправку этого же предложения.');
		}
		return $this->redirect(['index','id'=>$id]);
	}

	/** Выбор полей обязателен при принятии. Запрос слияния требует отдельного разбора пары. */
	public function actionDecide(string $id): Response
	{
		$db = Yii::$app->db;
		$site = Identity::installation($db);
		if (!$site || $site['hub_uuid'] !== $site['uuid']) throw new ForbiddenHttpException();
		$request = Yii::$app->request;
		$action = $request->post('decision');
		$reason = $request->post('reason');
		$accepted = $action === 'reject' ? [] : $request->post('accepted');
		if (!in_array($action, ['approve','reject'], true) || !is_string($reason) || trim($reason) === ''
			|| !is_array($accepted) || !array_is_list($accepted) || ($action === 'approve' && !$accepted)) {
			throw new BadRequestHttpException('Укажите обоснование. Для принятия отметьте поля.');
		}
		try {
			Identity::check($id);
			$row = Proposal::get($db, $id);
			if ($row['state'] !== 'pending' || $request->post('hash') !== Catalog::hash($row['payload'])) {
				throw new DomainException('Предложение изменилось. Повторите проверку.');
			}
			foreach ($accepted as $field) {
				if ($row['payload']['kind'] === 'merge' || !in_array($field, Snapshot::FIELDS['soft'], true)
					|| !array_key_exists($field, $row['payload']['fields'])) {
					throw new BadRequestHttpException('Неизвестное поле решения.');
				}
			}
			Proposal::decide($db, $id, $accepted, trim($reason), 'user:'.Yii::$app->user->id);
		} catch (DomainException $error) {
			throw new ConflictHttpException($error->getMessage(), 0, $error);
		}
		return $this->redirect(['index','id'=>$id]);
	}

	/** Гость не видит журнал. */
	public function testIndex(): array
	{
		return [['name'=>'guest','response'=>401]];
	}

	/** Гость не открывает предложение по чужой карточке. */
	public function testCreate(): array
	{
		return [['name'=>'guest','GET'=>['id'=>9400],'response'=>401]];
	}

	/** Отправка не разрешена анонимно. */
	public function testSend(): array
	{
		return [['name'=>'guest','POST'=>['id'=>'unknown'],'response'=>401]];
	}

	/** Гость не принимает решений. */
	public function testDecide(): array
	{
		return [['name'=>'guest','POST'=>['id'=>'unknown'],'response'=>401]];
	}
}
