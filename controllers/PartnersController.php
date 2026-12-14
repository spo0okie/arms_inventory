<?php

namespace app\controllers;

use app\components\DynaGridWidget;
use app\helpers\QueryHelper;
use app\models\Users;
use app\models\UsersSearch;
use Yii;
use app\models\Partners;

/**
 * PartnersController implements the CRUD actions for Partners model.
 */
class PartnersController extends ArmsBaseController
{
	public $modelClass=Partners::class;
	
	public function disabledActions()
	{
		return ['item-by-name',];
	}

	/** Показывает карточку с документами и фильтруемым списком сотрудников контрагента. */
	public function actionView(int $id)
	{
		$model=$this->findModel($id);
		// Вкладка документов и её счётчик используют одну выборку в порядке связи.
		$model->populateRelation('docs',$model->getDocs()->with(['currency','techs','licItems','services'])->all());

		$gridId='org-struct-users-index';
		$searchModel=new UsersSearch();
		$columns=DynaGridWidget::fetchVisibleAttributes($searchModel,$gridId,Users::$defaultColumns);
		$dataProvider=QueryHelper::searchInContext($searchModel,Yii::$app->request->queryParams,['org_id'=>$id],$columns,$gridId);
		return $this->render('view',compact('model','searchModel','dataProvider'));
	}
}
