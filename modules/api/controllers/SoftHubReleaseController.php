<?php

namespace app\modules\api\controllers;

use app\components\softHub\{HubAccess, Publication};
use OpenApi\Attributes as OA;
use Yii;
use yii\rest\Controller;
use yii\web\NotFoundHttpException;

/** Только опубликованный неизменяемый выпуск. */
final class SoftHubReleaseController extends Controller
{
	/** Возвращает единую ревизию целиком. */
	#[OA\Get(path:'/api/soft-hub-release',summary:'Опубликованный справочник ПО и слияния',security:[['softHub'=>[]]],
		responses:[new OA\Response(response:200,description:'Номер, снимок, операции и SHA-256'),
			new OA\Response(response:404,description:'Выпуска пока нет')])]
	public function actionIndex(): array
	{
		return HubAccess::endpoint('pull',static fn()=>Publication::latest(Yii::$app->db) ?? throw new NotFoundHttpException(),method:'GET');
	}
}
