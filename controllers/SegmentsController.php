<?php

namespace app\controllers;

use app\helpers\QueryHelper;
use app\models\NetworksSearch;
use app\models\ServicesSearch;
use Yii;
use app\models\Segments;
use yii\data\ActiveDataProvider;
use yii\web\NotFoundHttpException;


/**
 * SegmentsController implements the CRUD actions for Segments model.
 *
 * Управляет сетевыми сегментами (Segments).
 * Предоставляет компактный список сегментов и детальную страницу
 * с привязанными сетями (Networks) и сервисами (Services).
 */
class SegmentsController extends ArmsBaseController
{
	public $modelClass=Segments::class;

	public function accessMap()
	{
		return array_merge_recursive(parent::accessMap(),[
			'view'=>['list','matrix'],
		]);
	}

	/**
	 * Отображает компактную таблицу всех сегментов (partial view).
	 *
	 * Рендерит шаблон table-compact без пагинации и сортировки.
	 * Если модель имеет атрибут archived — по умолчанию фильтрует архивные записи.
	 *
	 * GET-параметры:
	 * - showArchived (bool, опционально): если true — включает архивные сегменты
	 *
	 * @return mixed
	 */
	public function actionList() {
		// Цветовой маркер нужен имени каждого сегмента и в компактном списке.
		$query=($this->modelClass)::find()->with('marker');
		$model= new $this->modelClass();
		if ($model->hasAttribute('archived')) {
			if (!Yii::$app->request->get('showArchived',$this->defaultShowArchived))
				$query->where(['not',['IFNULL(archived,0)'=>1]]);
		}

		$dataProvider = new ActiveDataProvider([
			'query' => $query,
			'pagination' => false,
			'sort'=>false
		]);

		return $this->renderPartial('table-compact', [
			'dataProvider' => $dataProvider,
		]);
	}


	/**
	 * Acceptance test data for actionList.
	 *
	 * Открывает компактную таблицу сегментов без параметров.
	 * Тестовые записи Segments создаются через getTestData() перед запросом.
	 * Ожидается HTTP 200.
	 *
	 * @return array
	 */
	public function testList(): array
	{
		return [[
			'name' => 'default',
			'GET' => [],
			'response' => 200,
		]];
	}
	/**
	 * Матрица межсегментного доступа (issue #220): сегменты-субъекты × сегменты-ресурсы.
	 *
	 * В ячейке — записи доступа, у которых ресурсом ACL обозначен сегмент, а субъектом —
	 * тоже сегмент (см. Segments::accessMatrix()). Доступы, нацеленные на конкретные
	 * узлы/сервисы/сети сегмента, и доступы с несегментным субъектом в матрицу не входят:
	 * они видны на странице сегмента и во входящих соединениях сети.
	 *
	 * GET-параметры:
	 * - showArchived (bool, опционально): если true — включает архивные сегменты
	 *
	 * @return mixed
	 */
	public function actionMatrix()
	{
		$query=Segments::find()->orderBy(['name'=>SORT_ASC]);
		if (!Yii::$app->request->get('showArchived',false))
			$query->where(['not',['IFNULL(archived,0)'=>1]]);

		$this->view->params['layout-container'] = 'container-fluid';

		return $this->render('matrix', [
			'segments' => $query->all(),
			'matrix' => Segments::accessMatrix(),
		]);
	}

	/**
	 * Acceptance test data for actionMatrix: страница открывается без параметров.
	 * @return array
	 */
	public function testMatrix(): array
	{
		return [[
			'name' => 'default',
			'GET' => [],
			'response' => 200,
		]];
	}

    /**
     * Отображает страницу сегмента с привязанными сетями и сервисами.
     *
     * Инициализирует NetworksSearch (фильтр по segments_id) и ServicesSearch
     * (фильтр по segment_id), передавая archived из GET.
     *
     * GET-параметры:
     * - id           (int, обязательно):  ID сегмента
     * - showArchived (bool, опционально): если true — включает архивные сети и сервисы
     *
     * @param int $id GET: ID сегмента
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionView(int $id)
    {
		// Обе вкладки относятся к текущему сегменту и используют общий переключатель архива.
		$params=Yii::$app->request->queryParams;
		$archived=$params['showArchived']??false;
		$networksSearch=new NetworksSearch(['archived'=>$archived]);
		$networksProvider=QueryHelper::searchInContext($networksSearch,$params,['segments_id'=>$id]);
		$servicesSearch=new ServicesSearch(['archived'=>$archived]);
		$servicesProvider=QueryHelper::searchInContext($servicesSearch,$params,['segment_id'=>$id]);


		return $this->render('view', [
            'model' => $this->findModel($id),
			'networksSearch' => $networksSearch,
			'networksProvider' => $networksProvider,
			'servicesSearch' => $servicesSearch,
			'servicesProvider' => $servicesProvider,
        ]);
    }

}
