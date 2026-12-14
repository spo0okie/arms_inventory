<?php

namespace app\controllers\traits;

use app\generation\ModelFactory;
use app\models\Users;
use yii\web\BadRequestHttpException;
use yii\web\Response;

/** Общее действие для вкладок привязок группы лицензий, закупки и ключа. */
trait LicUnlinkTrait
{
	/** Переход по ссылке без подтверждённой отправки формы не меняет назначения. */
	public function behaviors()
	{
		$behaviors=parent::behaviors();
		$behaviors['verbs']['actions']['unlink']=['POST'];
		return $behaviors;
	}

	/** Снимает одно назначение и возвращает пользователя в исходную карточку. */
	public function actionUnlink(int $id, ?int $soft_id=null, ?int $arms_id=null, ?int $users_id=null, ?int $comps_id=null): Response
	{
		$model=$this->findModel($id);
		$targets=array_filter([
			'soft_ids'=>$soft_id, 'arms_ids'=>$arms_id, 'users_ids'=>$users_id, 'comps_ids'=>$comps_id,
		],static fn($value)=>$value!==null);
		$field=array_key_first($targets);
		// Только группа имеет собственную связь с ПО. Закупки и ключи её наследуют.
		if (count($targets)!==1 || $targets[$field]<=0 || !isset($model->getLinksSchema()[$field])) {
			throw new BadRequestHttpException('Укажите один объект, закреплённый за лицензией.');
		}

		// Сохраняем через модель для обновления истории и сохранения комментариев остальных связей.
		$ids=$model->$field;
		if (in_array($targets[$field],$ids)) {
			$model->$field=array_values(array_diff($ids,$targets));
			if (!$model->save()) {
				throw new BadRequestHttpException(implode(' ', $model->getFirstErrors()));
			}
		}
		return $this->redirect(['view','id'=>$model->id]);
	}

	/** Для проверки маршрута создаём отдельное назначение, не затрагивая данные остальных сценариев. */
	public function testUnlink(): array
	{
		$user=ModelFactory::create(Users::class,['empty'=>true]);
		$model=ModelFactory::create($this->modelClass,['empty'=>true,'overrides'=>['users_ids'=>[$user->id]]]);
		return [[
			'name'=>'user', 'GET'=>['id'=>$model->id,'users_id'=>$user->id],
			'POST'=>[], 'response'=>302,
		]];
	}
}
