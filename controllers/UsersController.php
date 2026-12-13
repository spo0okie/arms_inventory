<?php

namespace app\controllers;

use app\components\DynaGridWidget;
use Yii;
use app\models\Users;
use yii\helpers\Url;
use yii\web\NotFoundHttpException;

/**
 * UsersController implements the CRUD actions for Users model.
 */
class UsersController extends ArmsBaseController
{
	
	public function accessMap()
	{
		return array_merge_recursive(parent::accessMap(),[
			'view'=>['item-by-login'],
			'edit'=>['uploads'],
		]);
	}

	/**
	 * Страница загрузки/редактирования фотографий сотрудника.
	 *
	 * Рендерит форму загрузки изображений (kartik FileInput), привязывающую
	 * загружаемые сканы к сотруднику через users_id (по образцу Places/uploads).
	 * Портрет для выгрузки в Bitrix определяется как последнее по дате изображение.
	 *
	 * GET-параметры:
	 * @param int $id ID сотрудника (Users)
	 *
	 * @return string
	 * @throws NotFoundHttpException если сотрудник не найден
	 */
	public function actionUploads(int $id)
	{
		return $this->render('uploads', [
			'model' => $this->findModel($id),
		]);
	}

	/**
	 * Acceptance-данные для {@see actionUploads()}: страница открывается без
	 * предзагруженных фото — достаточно существующего сотрудника (getTestData()['full']).
	 *
	 * @return array
	 */
	public function testUploads(): array
	{
		$testData = $this->getTestData();
		return [[
			'name' => 'uploads page',
			'GET' => ['id' => $testData['full']->id],
			'response' => 200,
		]];
	}
	

	/** Согласует поиск по ФИО с сохранённой раскладкой перед выводом общего списка. */
	public function actionIndex()
	{
		$request=Yii::$app->request;
		$filters=$request->get('UsersSearch');
		$id=DynaGridWidget::resolveGridId(Users::class);
		// Главная передаёт shortName. В начальной раскладке это и есть видимое поле ФИО.
		if (is_array($filters) && DynaGridWidget::fetchVisibleColumns($id)!==null) {
			if (!empty($filters['shortName'])) $filters['Ename']??=$filters['shortName'];
			foreach (['Ename','shortName'] as $field) {
				if (!DynaGridWidget::tableColumnIsVisible($id,$field)) unset($filters[$field]);
			}
			// Поиск, ссылки сортировки и возврат из карточки используют одни параметры.
			$request->setQueryParams(['UsersSearch'=>$filters]+$request->queryParams);
			$request->setUrl(Url::current());
		}
		return parent::actionIndex();
	}
	
	
	/**
	 * Отображает карточку пользователя, найденного по логину (поле `Login`).
	 * Рендерит partial-view «item».
	 *
	 * GET-параметры:
	 * @param string $login  Логин пользователя (Users.Login)
	 *
	 * @return mixed
	 * @throws NotFoundHttpException если пользователь не найден
	 */
	public function actionItemByLogin($login)
	{
		if (($model = Users::findOne(['Login'=>$login])) !== null) {
			return $this->renderPartial('item', ['model' => $model]);
		}
		
		throw new NotFoundHttpException('The requested page does not exist.');
	}
	/**
	 * Тестирует actionItemByLogin: запрашивает карточку пользователя с логином 'guest'.
	 * Пользователь 'guest' присутствует в окружении по умолчанию (гостевой аккаунт Yii2).
	 * Ожидает HTTP 200.
	 *
	 * @return array
	 */
	public function testItemByLogin(): array
	{
		return [[
			'name' => 'default',
			'GET' => ['login' => 'guest'],
			'response' => 200,
		]];
	}
	public $modelClass=Users::class;
	
	/**
	 * Отображает карточку пользователя, найденного по полному имени (поле `Ename`).
	 * Рендерит partial-view «item».
	 *
	 * GET-параметры:
	 * @param string $name  Полное ФИО пользователя (Users.Ename)
	 *
	 * @return mixed
	 * @throws NotFoundHttpException если пользователь не найден
	 */
	public function actionItemByName($name)
	{
		if (($model = Users::findOne(['Ename'=>$name])) !== null) {
			return $this->renderPartial('item', ['model' => $model]);
		}
		
		throw new NotFoundHttpException('The requested page does not exist.');
	}
	
}
