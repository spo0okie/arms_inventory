<?php

namespace app\modules\api\controllers;

use app\components\softHub\{HubAccess, Observations};
use OpenApi\Attributes as OA;
use Yii;
use yii\rest\Controller;

/** Входящие наблюдения не дают права записи в каталог и доступа к стандартным CRUD. */
#[OA\SecurityScheme(securityScheme: 'softHub', type: 'http', scheme: 'bearer')]
final class SoftHubObservationsController extends Controller
{
	/** Принимает абсолютные значения только от зарегистрированных источников. */
	#[OA\Post(
		path: '/api/soft-hub-observations',
		summary: 'Отфильтрованные неизвестные отпечатки ПО',
		security: [['softHub'=>[]]],
		requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
			required: ['id','observations'], additionalProperties: false,
			properties: [
				new OA\Property(property: 'id', type: 'integer', minimum: 1),
				new OA\Property(property: 'observations', type: 'array', minItems: 1, maxItems: Observations::LIMIT,
					items: new OA\Items(type: 'object', additionalProperties: false,
						required: ['name','publisher','version','count'], properties: [
							new OA\Property(property: 'name', type: 'string', maxLength: 512),
							new OA\Property(property: 'publisher', type: 'string', maxLength: 512),
							new OA\Property(property: 'version', type: 'string', maxLength: 512, nullable: true),
							new OA\Property(property: 'count', type: 'integer', minimum: 1, maximum: 2147483647),
						])),
			])),
		responses: [
			new OA\Response(response: 200, description: 'Подтверждение id, digest, source_uuid, hub_uuid'),
			new OA\Response(response: 400, description: 'Ошибка формата или повторный ID с другим содержимым'),
			new OA\Response(response: 401, description: 'Нет действительного ключа'),
			new OA\Response(response: 403, description: 'Нет разрешения на передачу наблюдений'),
			new OA\Response(response: 413, description: 'Тело запроса больше 1 МиБ'),
			new OA\Response(response: 429, description: 'Превышен лимит обращений'),
		]
	)]
	public function actionCreate(): array
	{
		return HubAccess::endpoint('observations', static fn($source, $batch)=>
			Observations::receive(Yii::$app->db, $source, $batch), Observations::MAX_BYTES);
	}
}
