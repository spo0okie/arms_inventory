<?php

namespace app\controllers;

use app\models\OrgPhones;

/**
 * OrgPhonesController implements the CRUD actions for OrgPhones model.
 */
class OrgPhonesController extends ArmsBaseController
{
	
	public $modelClass=OrgPhones::class;
	
	public function disabledActions()
	{
		return ['item-by-name',];
	}
	
	public function routeOnUpdate($model)
	{
		/** @var OrgPhones $model */
		return $model->services_id?
			['services/view','id'=>$model->services_id]:
			['org-phones/view','id'=>$model->id];
	}
	
	public function routeOnDelete($model)
	{
		/** @var OrgPhones $model */
		return $model->services_id?
			['services/view','id'=>$model->services_id]:
			['org-phones/index'];
	}
}
