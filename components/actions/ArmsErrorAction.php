<?php


namespace app\components\actions;

use app\controllers\ArmsBaseController;
use app\models\base\ArmsModel;
use app\models\HistoryModel;
use Yii;
use yii\web\NotFoundHttpException;
use yii\web\ErrorAction;

/**
 *
 * @property-read mixed $viewRenderParams
 */
class ArmsErrorAction extends ErrorAction
{
	
	/** Для исчезнувшего объекта сохраняем статус 404 и предлагаем его журнал. */
	public function run()
	{
		$action=Yii::$app->requestedAction;
		$id=Yii::$app->requestedParams['id']??null;
		if (!$this->exception instanceof NotFoundHttpException || !$id
			|| !$action?->controller instanceof ArmsBaseController
			|| !in_array($action->id,['view','ttip'],true)) {
			return parent::run();
		}

		// Класс берём только из исходного контроллера. 404 может относиться и к вложенному объекту.
		$class=$action->controller->modelClass;
		if (!is_subclass_of($class,ArmsModel::class)
			|| !($history=(new $class())->getHistoryClass())
			|| !is_subclass_of($history,HistoryModel::class)
			|| !$history::find()->where(['master_id'=>$id])->exists()
			|| $class::find()->where(['id'=>$id])->exists()) {
			return parent::run();
		}

		Yii::$app->response->setStatusCode(404);
		$params=['journal'=>['/history/journal','class'=>$history,'id'=>$id]];
		if (Yii::$app->request->isAjax || $action->id==='ttip') {
			// Tooltipster может вставить только специально подготовленный фрагмент ошибки.
			Yii::$app->response->headers->set('X-Arms-Deleted','1');
			return $this->controller->renderPartial('error/deleted',$params);
		}
		return $this->controller->render('error/deleted',$params);
	}

	/** Выбирает шаблон ошибки по HTTP-коду. */
	protected function renderHtmlResponse(): string
	{
		//это как в родителе
		$view=$this->view ?: $this->id;

		//ищем что ща ошибку обрабатываем
		if (($exception = Yii::$app->errorHandler->exception) !== null) {
			//ищем код
			$code = $exception->statusCode ?? $exception->getCode();
			//для кода составляем кастомную страничку
			$viewPath = Yii::$app->controller->getViewPath() . '/error/' . $code . '.php';
			//если она есть - то ее и будем отображать
			if (is_file($viewPath)) $view='error/'.$code;
		}

		return $this->controller->render($view, $this->getViewRenderParams());
	}
}