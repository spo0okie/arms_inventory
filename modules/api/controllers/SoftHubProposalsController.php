<?php

namespace app\modules\api\controllers;

use app\components\softHub\{HubAccess, Proposal};
use OpenApi\Attributes as OA;
use Yii;
use yii\rest\Controller;

/** Подача и запрос решения по неизменяемому предложению. */
final class SoftHubProposalsController extends Controller
{
	/** Повтор того же тела возвращает актуальное состояние без повторного ревью. */
	#[OA\Post(path:'/api/soft-hub-proposals',summary:'Передать изменения полей ПО или предложить слияние',
		security:[['softHub'=>[]]], requestBody:new OA\RequestBody(required:true,content:new OA\JsonContent(
			type:'object',additionalProperties:false,required:['proposal_id','hub_uuid','base_revision','uuid','kind','target_uuid','fields'],
			properties:[
				new OA\Property(property:'proposal_id',type:'string',format:'uuid'),
				new OA\Property(property:'hub_uuid',type:'string',format:'uuid'),
				new OA\Property(property:'base_revision',type:'string',maxLength:64),
				new OA\Property(property:'uuid',type:'string',format:'uuid'),
				new OA\Property(property:'kind',type:'string',enum:['manual','ai','merge']),
				new OA\Property(property:'target_uuid',type:'string',format:'uuid',nullable:true),
				new OA\Property(property:'fields',description:'Изменённые поля, для слияния пустой массив'),
			])), responses:[
			new OA\Response(response:200,description:'Состояние, принятые поля и причина'),
			new OA\Response(response:400,description:'Неверное или изменённое предложение'),
			new OA\Response(response:403,description:'Нет права подачи предложений'),
		])]
	public function actionCreate(): array
	{
		return HubAccess::endpoint('proposals',static fn($source,$payload)=>Proposal::receive(Yii::$app->db,$source,$payload));
	}
}
