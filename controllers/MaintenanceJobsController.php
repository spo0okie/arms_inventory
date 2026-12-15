<?php

namespace app\controllers;

use app\helpers\ArrayHelper;
use app\models\MaintenanceJobs;
use app\models\MaintenanceJobsSearch;
use Yii;
use yii\helpers\Html;
use yii\web\NotFoundHttpException;


/**
 * MaintenanceJobsController implements the CRUD actions for MaintenanceJobs model.
 */
class MaintenanceJobsController extends ArmsBaseController
{
	
	public function accessMap()
	{
		return array_merge_recursive(parent::accessMap(),[
			'view'=>['children-tree','index-tree'],
		]);
	}
	
	/**
	 * Список заданий технического обслуживания в виде иерархического дерева.
	 *
	 * Строит плоское дерево из всех MaintenanceJobs с учётом вложенности (parent_id).
	 * Пагинация отключена — дерево отображается целиком.
	 * Также вычисляет количество записей при переключении фильтра архивных заданий
	 * (для кнопки «показать/скрыть архивные»).
	 *
	 * GET-параметры:
	 *  - showArchived (bool, опционально) — включить архивные задания.
	 *  - Любые фильтры из MaintenanceJobsSearch (через queryParams).
	 *
	 * @return mixed
	 */
	public function actionIndexTree()
	{
		$params=Yii::$app->request->queryParams;
		$searchModel=new MaintenanceJobsSearch(['archived'=>$params['showArchived']??false,'disablePagination'=>true]);
		// В альтернативном дереве тоже учитываем только достижимые от корня строки.
		$switchArchived=clone $searchModel;
		$switchArchived->archived=!$switchArchived->archived;
		$switchArchivedCount=(int)MaintenanceJobs::treeIds(source:$switchArchived->search($params)->query)->count();

		$dataProvider=$searchModel->search($params);
		return $this->render('/layouts/index', [
			'searchModel' => $searchModel,
			'dataProvider' => ArrayHelper::treeProvider($dataProvider),
			'switchArchivedCount' => $switchArchivedCount,
			'additionalCreateButton' => ' // '.Html::a('Список','index'),
			'model' => new MaintenanceJobs(),
		]);
	}
	
	/**
	 * Acceptance test data for IndexTree.
	 *
	 * Вызывает action без GET-параметров и без предварительных данных.
	 * Это минимальный smoke-тест: проверяет, что страница дерева отрисовывается
	 * с кодом 200 даже при пустой таблице.
	 *
	 * Для полноценного теста необходимо создать несколько MaintenanceJobs
	 * с parent_id через getTestData()['full'] и убедиться, что дерево
	 * корректно строится и сортируется.
	 */
	public function testIndexTree(): array
	{
		$this->getTestData();
		return [[]];//default smoke-test: no GET params, checks 200 with existing data
	}
	
	public $modelClass=MaintenanceJobs::class;
	
	/**
	 * Список заданий технического обслуживания в табличном виде.
	 *
	 * Переопределяет базовый actionIndex: добавляет кнопку переключения
	 * на представление в виде дерева («Дерево» → /maintenance-jobs/index-tree).
	 *
	 * GET-параметры: любые фильтры MaintenanceJobsSearch (через queryParams).
	 *
	 * @return mixed
	 */
	public function actionIndex ()
	{
		$this->additionalCreateButton=' // '.Html::a('Дерево','index-tree');
		return parent::actionIndex();
	}
	
	/**
	 * Дерево дочерних заданий технического обслуживания.
	 *
	 * Рекурсивно собирает все дочерние задания (по parent_id) для указанного
	 * задания и рендерит их в виде дерева через partial-шаблон 'children-tree'.
	 * Используется для AJAX-вставки поддерева в родительский список.
	 *
	 * GET-параметры:
	 * @param int $id Идентификатор корневого MaintenanceJobs.
	 *
	 * @return mixed
	 * @throws NotFoundHttpException если задание с данным id не найдено
	 */
	public function actionChildrenTree(int $id)
	{
		/** @var MaintenanceJobs $model */
		$model=$this->findModel($id);
		
		// Подзапрос включает корень и все уровни ветви без поштучной загрузки детей.
		$searchModel=new MaintenanceJobsSearch([
			'ids'=>MaintenanceJobs::treeIds([$model->id]),
			'archived'=>Yii::$app->request->get('showArchived',false),
			'disablePagination'=>true,
		]);
		$dataProvider=$searchModel->search(Yii::$app->request->queryParams);
		$tree=ArrayHelper::treeProvider($dataProvider,$model->parent_id);
		Yii::$app->response->headers->set('X-Pagination-Total-Count',$tree->totalCount);

		return $this->renderAjax('/layouts/children-tree',[
			'model'=>$model,
			'dataProvider'=>$tree,
		]);
	}

	/**
	 * Проверка AJAX-вкладки с родительским и дочерним заданиями.
	 * Полноту ветви при ограничении размера страницы проверяет SpecialTablesTest.
	 */
	public function testChildrenTree(): array
	{
		$parent = \app\generation\ModelFactory::create(\app\models\MaintenanceJobs::class, ['empty' => false]);
		\app\generation\ModelFactory::create(\app\models\MaintenanceJobs::class, ['overrides' => ['parent_id' => $parent->id]]);
		return [[
			'name'     => 'default',
			'GET'      => ['id' => $parent->id],
			'response' => 200,
		]];
	}

}
