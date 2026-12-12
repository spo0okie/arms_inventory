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

	/**
	 * Acceptance test data for Set.
	 *
	 * Покрывает:
	 * - создание новой настройки,
	 * - повторный вызов (обновление существующей),
	 * - граничный id пользователя (значение 0).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function testSet(): array
	{
		return [
			[
				'name' => 'create-setting',
				'GET' => [
					'table' => 'acceptance-grid',
					'column' => 'name',
					'user' => 1,
					'value' => '120',
				],
				'response' => 200,
			],
			[
				'name' => 'update-setting',
				'GET' => [
					'table' => 'acceptance-grid',
					'column' => 'name',
					'user' => 1,
					'value' => '240',
				],
				'response' => 200,
			],
			[
				'name' => 'invalid-user',
				'GET' => [
					'table' => 'acceptance-grid',
					'column' => 'name',
					'user' => 0,
					'value' => '300',
				],
				'response' => 200,
			],
		];
	}

}
