<?php

namespace app\controllers;

use app\helpers\QueryHelper;
use app\models\SoftSearch;
use Yii;
use app\models\SoftLists;
use yii\web\NotFoundHttpException;


/**
 * SoftListsController implements the CRUD actions for SoftLists model.
 */
class SoftListsController extends ArmsBaseController
{
	public $modelClass=SoftLists::class;
	// Служебные имена нужны при создании списка, поэтому оставляем пояснение на виду.
	public $additionalCreateButton=' <b>soft_ignore</b> — список игнорируемого ПО, <b>soft_agreed</b> — согласованного.';


    /**
     * Displays a single SoftLists model.
     * @param integer $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionView(int $id)
    {
		$searchModel = new SoftSearch();
		// В карточке задан один список, хотя программа может входить в несколько.
		$dataProvider=QueryHelper::searchInContext($searchModel,Yii::$app->request->queryParams,['soft_lists_ids'=>$id]);
    	
        return $this->render('view', [
			'searchModel' => $searchModel,
			'dataProvider' => $dataProvider,
            'model' => $this->findModel($id),
        ]);
    }

}
