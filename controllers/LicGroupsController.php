<?php

namespace app\controllers;

use app\controllers\traits\LicUnlinkTrait;

use app\models\LicGroups;
use yii\web\NotFoundHttpException;

/**
 * LicGroupsController implements the CRUD actions for LicGroups model.
 */
class LicGroupsController extends ArmsBaseController
{
	use LicUnlinkTrait;
	
	/**
	 * Acceptance test data for Link.
	 *
	 * Пропускается, так как для теста необходимо:
	 *  - создать LicGroup через getTestData()['full'];
	 *  - создать и привязать хотя бы один из связанных объектов:
	 *    Soft, Arms, Users или Comps (их IDs передаются через many-to-many).
	 * Без этих данных тест привязки не может быть выполнен корректно.
	 */
	public function testLink(): array
	{
		return self::skipScenario('default', 'requires LicGroup with linked soft/arms/users/comps — prepare via getTestData() and link objects manually');
	}
	public function disabledActions()
	{
		return ['item-by-name',];
	}

    /**
     * Страница просмотра группы лицензий.
     *
     * Данные для вкладок пользователей, ОС и АРМ загружает общий шаблон lic-links/tabs.
     *
     * GET-параметры:
     * @param int $id Идентификатор LicGroups.
     *
     * @return mixed
     * @throws NotFoundHttpException если запись не найдена
     */
    public function actionView(int $id)
    {
        return $this->render('view', ['model' => $this->findModel($id)]);
    }
	
	
	public $modelClass=LicGroups::class;


}
