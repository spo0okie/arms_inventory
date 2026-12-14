<?php

namespace app\controllers;

use app\models\ui\UiTablesCols;
use Yii;
use yii\web\BadRequestHttpException;


/**
 * UiTablesColsController implements the CRUD actions for UiTablesCols model.
 */
class UiTablesColsController extends ArmsBaseController
{
	/**
	 * Возвращает список отключенных действий базового CRUD.
	 *
	 * Контроллер работает только с endpoint `set`; inherited CRUD-методы
	 * для этой модели не используются и отключаются точечно.
	 *
	 * @return array<string>
	 */
	public function disabledActions(): array
	{
		return ['index', 'async-grid', 'item', 'item-by-name', 'ttip', 'view', 'validate', 'create', 'update', 'delete', 'editable'];
	}

	public function accessMap()
	{
		return [ArmsBaseController::PERM_AUTHENTICATED=>['set','get','delete']];
	}
	
	
	/**
	 * Сохраняет настройку текущего пользователя. Старый клиент передаёт ширину через GET.
	 * Идентификатор пользователя из запроса не используется.
	 */
	public function actionSet(string $table, string $column, ?string $value=null): void
	{
		$request=Yii::$app->request;
		$mode=$request->post('wrapMode');
		$field=$mode===null ? 'width' : 'wrapMode';
		$setting=$mode ?? $request->post('value',$value);
		if (!is_string($setting) || !UiTablesCols::saveSetting($table,$column,(int)Yii::$app->user->id,$field,$setting)) {
			throw new BadRequestHttpException('Не удалось сохранить настройку колонки.');
		}
	}

	/** Без сессии даже переданный клиентом ID не позволяет менять персональные настройки. */
	public function testSet(): array
	{
		// Сохранение после входа проверяет AuthorizationModesCest.
		$params = ['table'=>'guest-grid', 'column'=>'name'];
		return [
			['name'=>'guest-width', 'GET'=>$params + ['user'=>1, 'value'=>'12'], 'response'=>400],
			['name'=>'guest-wrap', 'GET'=>$params, 'POST'=>['wrapMode'=>'wrap'], 'response'=>400],
		];
	}
}
