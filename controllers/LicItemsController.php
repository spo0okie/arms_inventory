<?php

namespace app\controllers;

use app\controllers\traits\LicUnlinkTrait;

use app\models\Contracts;
use Yii;
use app\models\LicItems;
use yii\web\NotFoundHttpException;


/**
 * LicItemsController implements the CRUD actions for LicItems model.
 */
class LicItemsController extends ArmsBaseController
{
	use LicUnlinkTrait;
	
	/**
	 * Acceptance test data for Contracts.
	 *
	 * Проверяет страницу контрактов для существующей лицензионной позиции.
	 * Использует getTestData()['full'] — полностью заполненный экземпляр LicItems,
	 * сохранённый в БД. Это гарантирует стабильный id без жёсткой зависимости
	 * от конкретной записи в БД (в отличие от устаревшего макроса {anyId}).
	 */
	public function testContracts(): array
	{
		$testData = $this->getTestData();
		return [[
			'name' => 'default',
			'GET' => ['id' => $testData['full']->id],
			'response' => 200,
		]];
	}
	
	/**
	 * Acceptance test data for Link.
	 *
	 * Пропускается, так как для теста необходимо:
	 *  - создать LicItems через getTestData()['full'];
	 *  - создать и привязать хотя бы один из объектов: Soft, Arms, Users или Comps.
	 * Без предварительно подготовленных связанных объектов тест привязки
	 * не может быть выполнен корректно.
	 */
	public function testLink(): array
	{
		return self::skipScenario('default', 'requires LicItems with linked soft/arms/users/comps — prepare via getTestData() and link objects manually');
	}
	
	public function accessMap()
	{
		return array_merge_recursive(parent::accessMap(),[
			'view'=>['hint-arms','contracts'],
		]);
	}
	
	public function disabledActions()
	{
		return ['item-by-name',];
	}
	
	/**
	 * Возвращает подсказку (hint) ARM-объектов, связанных с лицензионной позицией через контракты.
	 *
	 * Используется для автодополнения поля выбора АРМ в форме редактирования:
	 * метод находит контракты, привязанные к LicItems, и через них — список
	 * связанных АРМ, пригодных для привязки.
	 *
	 * GET-параметры:
	 * @param int    $id   Идентификатор LicItems.
	 * @param string $form Имя формы-получателя подсказки (например, 'LicItems').
	 *
	 * @return mixed Сырой HTML/JSON-фрагмент подсказки или null если модель не найдена.
	 * @throws NotFoundHttpException если LicItems с данным id не найдена
	 */
	public function actionHintArms(int $id, string $form)
	{
		if ($model=$this->findModel($id)) {
			/** @var $model LicItems */
			return Yii::$app->formatter->asRaw(Contracts::fetchArmsHint($model->contracts_ids,$form));
		}
		return null;
	}


	/**
	 * Displays a single Arms model.
	 * @param int $id
	 * @return mixed
	 * @throws NotFoundHttpException if the model cannot be found
	 */
	/*public function actionContracts(int $id)
	{
		return $this->renderAjax('contracts', ['model' => $this->findModel($id)]);
	}*/


	/**
	 * Acceptance test data for HintArms.
	 *
	 * Проверяет endpoint подсказки АРМ для существующей лицензионной позиции.
	 * id берётся из getTestData()['full'] — полностью заполненного экземпляра LicItems,
	 * сохранённого в БД. Параметр form='test' — произвольное имя формы,
	 * достаточное для прохождения валидации без реального UI-контекста.
	 */
	public function testHintArms(): array
	{
		$testData=$this->getTestData();
		return [[
			'name' => 'default',
			'GET' => ['id' => $testData['full']->id, 'form' => 'test'],
			'response' => 200,
		]];
	}
	/**
	 * Страница просмотра лицензионной позиции.
	 *
	 * Данные для вкладок пользователей, ОС и АРМ загружает общий шаблон lic-links/tabs.
	 *
	 * GET-параметры:
	 * @param int $id Идентификатор LicItems.
	 *
	 * @return mixed
	 * @throws NotFoundHttpException если запись не найдена
	 */
    public function actionView(int $id)
    {
        return $this->render('view', ['model' => $this->findModel($id)]);
    }
	
	public $modelClass=LicItems::class;



}
