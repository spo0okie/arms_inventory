<?php

namespace app\controllers;

use app\components\llm\LlmClient;
use app\generation\ModelFactory;
use app\helpers\ArrayHelper;
use app\models\CompsSearch;
use app\models\LicGroupsSearch;
use Yii;
use app\models\Soft;
use app\models\SoftSearch;
use app\models\SoftVersionTagRule;
use yii\db\Query;
use yii\web\NotFoundHttpException;
use yii\helpers\Url;

/**
 * SoftController implements the CRUD actions for Soft model.
 */
class SoftController extends ArmsBaseController
{
	
	public function accessMap()
	{
		return array_merge_recursive(parent::accessMap(),[
			'edit'=>['select-update','generate-description','uploads','version-rule','delete-version-rule'],
		]);
	}
	
	public function disabledActions()
	{
		return ['item-by-name'];
	}

	/** Показывает каталог ПО с переключателем видимости компонентов. */
	public function actionIndex()
	{
		$request = Yii::$app->request;
		$showComponents = $request->get('showComponents');
		$searchModel = new SoftSearch();
		$allProducts = $searchModel->search($request->queryParams);
		// Продукт может входить в несколько списков ПО, но в каталоге учитывается один раз.
		$allProducts->query->distinct();

		$withoutComponents = clone $allProducts;
		$withoutComponents->query = clone $allProducts->query;
		$componentLink = (new Query())->from('soft_components')->where('soft_components.component_id = soft.id');
		$withoutComponents->query->andWhere(['not exists', $componentLink]);

		$componentCount = $allProducts->totalCount - $withoutComponents->totalCount;
		// Как в списке сервисов, показываем найденные компоненты при пустой выдаче без них.
		$showComponents = $showComponents === null
			? !$withoutComponents->totalCount && $componentCount > 0
			: (bool)$showComponents;

		return $this->render('index', [
			'searchModel'=>$searchModel,
			'dataProvider'=>$showComponents ? $allProducts : $withoutComponents,
			'showComponents'=>$showComponents,
			'componentDelta'=>$showComponents ? -$componentCount : $componentCount,
		]);
	}
	
	/**
	 * Рендерит всплывающую подсказку (tooltip) для записи ПО.
	 *
	 * GET:
	 *   id (int) — идентификатор ПО.
	 *   hitlist (string, опционально) — разделённый список строк для подсветки совпадений.
	 *
	 * @param int         $id      Идентификатор ПО
	 * @param string|null $hitlist Список строк для highlight (опционально)
	 * @return string HTML partial tooltip
	 * @throws NotFoundHttpException если ПО не найдено
	 */
	public function actionTtip(int $id, ?string $hitlist=null)
	{
		return $this->renderPartial('ttip', [
			'model' => $this->findModel($id),
			'hitlist' => $hitlist
		]);
	}

		
	/**
	 * Отображает страницу записи ПО со списком ПК, на которых оно установлено, и лицензиями.
	 *
	 * Загружает CompsSearch с фильтром по linkedSoft_ids и LicGroupsSearch с фильтром по soft_ids.
	 * GET: id (int) — идентификатор ПО.
	 *
	 * @param int $id Идентификатор ПО
	 * @return string HTML страницы ПО
	 * @throws NotFoundHttpException если ПО не найдено
	 */
	public function actionView(int $id)
	{
		$searchModel = new CompsSearch(['scenario'=>CompsSearch::SCENARIO_INSTALLATIONS]);
		$dataProvider = $searchModel->search(ArrayHelper::recursiveOverride(Yii::$app->request->queryParams,['CompsSearch'=>['linkedSoft_ids'=>$id]]));
		
		$licSearchModel = new LicGroupsSearch();
		$licProvider = $licSearchModel->search(ArrayHelper::recursiveOverride(Yii::$app->request->queryParams,['LicGroupsSearch'=>['soft_ids'=>$id]]));
		
		return $this->render('view', [
			'model' => $this->findModel($id),
			'searchModel'=>$searchModel,
			'dataProvider'=>$dataProvider,
			'licProvider'=>$licProvider,
			'versionRules'=>SoftVersionTagRule::findForSoft($id)->with('tag')->orderBy('id')->all(),
		]);
	}

	/** Ограничивает удаление правила POST-запросом с проверкой CSRF. */
	public function behaviors()
	{
		$behaviors = parent::behaviors();
		$behaviors['verbs']['actions']['delete-version-rule'] = ['POST'];
		$behaviors['verbs']['actions']['version-rule'] = ['GET','POST'];
		return $behaviors;
	}

	/** Ищет правило и проверяет привязку, если открыта карточка продукта. */
	private function findVersionRule(?int $id, int $ruleId): SoftVersionTagRule
	{
		$query = $id === null ? SoftVersionTagRule::find() : SoftVersionTagRule::findForSoft($id);
		return $query->andWhere(['id'=>$ruleId])->one()
			?? throw new NotFoundHttpException('Правило не найдено.');
	}

	/** Проверяет право на изменение правил тегирования версий. */
	public static function canEditVersionRules(): bool
	{
		return match (static::customizeAccessPermission(self::PERM_EDIT)) {
			self::PERM_EVERYONE => true,
			self::PERM_AUTHENTICATED => !Yii::$app->user->isGuest,
			default => Yii::$app->user->can(self::PERM_EDIT),
		};
	}

	/** Создаёт или редактирует правило тегирования установки ПО. */
	public function actionVersionRule(?int $id=null, ?int $ruleId=null)
	{
		if ($id !== null) $this->findModel($id);
		$rule = $ruleId === null ? new SoftVersionTagRule(['soft_ids'=>$id === null ? [] : [$id]]) : $this->findVersionRule($id, $ruleId);
		$returnUrl = $this->versionRuleReturnUrl($id);
		$conditions = $rule->getConditionsArray() ?? [];
		$request = Yii::$app->request;
		if ($request->isPost) {
			$rule->soft_ids = $request->post('soft_ids', []);
			$format = $request->post('format');
			$tagId = $request->post('tag_id');
			$rule->format = is_string($format) ? $format : '';
			$rule->tag_id = is_scalar($tagId) ? $tagId : null;
			// Каждая группа полей в форме принадлежит своему формату.
			$postedConditions = $request->post('conditions', []);
			$conditions = is_array($postedConditions) ? ($postedConditions[$rule->format] ?? []) : [];
			$rule->conditions = json_encode($conditions, JSON_THROW_ON_ERROR);
			if ($rule->save()) return $this->redirect($returnUrl);
		}
		return $this->render('version-rule', compact('rule','conditions','returnUrl'));
	}

	/** Удаляет общее правило со всеми привязками. */
	public function actionDeleteVersionRule(int $ruleId, ?int $id=null)
	{
		$this->findVersionRule($id, $ruleId)->delete();
		return $this->redirect($this->versionRuleReturnUrl($id));
	}

	private function versionRuleReturnUrl(?int $id): array
	{
		return $id === null ? ['/soft-version-tag-rule/index'] : ['view','id'=>$id,'tab'=>'version-rules'];
	}

	/** Сценарии открытия формы и сохранения нового правила. */
	public function testVersionRule(): array
	{
		$products = $this->getTestData();
		$softId = $products['full']->id;
		$rule = ModelFactory::create(SoftVersionTagRule::class, ['overrides'=>['soft_ids'=>[$softId]]]);
		return [
			['name'=>'create-form', 'GET'=>['id'=>$softId], 'response'=>200],
			['name'=>'edit-form', 'GET'=>['id'=>$softId, 'ruleId'=>$rule->id], 'response'=>200],
			[
				'name'=>'create', 'GET'=>['id'=>$softId], 'response'=>302,
				'POST'=>[
					'soft_ids'=>[$softId, $products['empty']->id],
					'tag_id'=>$rule->tag_id,
					'format'=>$rule->format,
					// Форма группирует условия по формату версии.
					'conditions'=>[$rule->format=>$rule->getConditionsArray()],
				],
			],
		];
	}

	/** Проверяет, что правило можно удалить только POST-запросом. */
	public function testDeleteVersionRule(): array
	{
		$softId = $this->getTestData()['empty']->id;
		$rule = ModelFactory::create(SoftVersionTagRule::class, ['overrides'=>['soft_ids'=>[$softId]]]);
		$params = ['id'=>$softId, 'ruleId'=>$rule->id];
		return [
			['name'=>'get-not-allowed', 'GET'=>$params, 'response'=>405],
			['name'=>'delete', 'GET'=>$params, 'POST'=>[], 'response'=>302],
		];
	}
	
	
		
	/**
     * Отображает форму создания нового ПО и обрабатывает её отправку.
     *
     * После успешного сохранения редиректит на страницу ПО (или на предыдущую при return=previous).
     *
     * GET (предзаполнение формы):
     *   manufacturers_id (int, опционально)    — ID производителя.
     *   descr (string, опционально)            — описание (автоматически обрезается префикс производителя).
     *   items (string, опционально)            — строки обнаружения ПО.
     * POST (поля Soft):
     *   descr (string)            — наименование ПО.
     *   manufacturers_id (int)    — производитель.
     *   items (array, опционально) — строки обнаружения.
     *
     * @return Response|string Форма создания или редирект после успеха
     */
    public function actionCreate()
    {
        $model = new Soft();

        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            if (Yii::$app->request->get('return')=='previous') return $this->redirect(Url::previous());
            return $this->redirect(['view', 'id' => $model->id]);
        }

        $model->manufacturers_id=Yii::$app->request->get('manufacturers_id');
        $descr=Yii::$app->request->get('descr');
        $cut=is_object($model->manufacturer)?$model->manufacturer->cutManufacturer($descr):'';
        if ($cut) $descr=trim(substr($descr,$cut));
        $model->descr=$descr;

        $model->items=Yii::$app->request->get('items');


        return $this->render('create', [
            'model' => $model,
        ]);
    }
	
	
		
	/**
	 * Отображает форму поиска и выбора ПО для добавления строки обнаружения.
	 *
	 * При указанном manufacturers_id выводит только продукты этого производителя
	 * (только названия). Без manufacturers_id — весь список ПО с именем производителя.
	 * В AJAX-режиме рендерит partial; иначе — полную страницу.
	 *
	 * GET:
	 *   name (string) — строка обнаружения для добавления к выбранному ПО.
	 *   manufacturers_id (int, опционально) — ограничить список производителем.
	 *
	 * @param string   $name             Строка обнаружения для добавления
	 * @param int|null $manufacturers_id ID производителя для фильтрации (опционально)
	 * @return string HTML формы выбора ПО
	 */
	public function actionSelectUpdate(string $name, ?int $manufacturers_id=null)
	{
		if (!is_null($manufacturers_id))
			//для случаев, если производитель определен, выводим его продукты (только названия самих продуктов)
			$items=\yii\helpers\ArrayHelper::map(Soft::fetchBy(['manufacturers_id'=>$manufacturers_id]),'id','descr');
		else
			//в ином случае выводим список всех продуктов с указанием производителя в названии
			$items= Soft::listItemsWithPublisher();
		
		
		return Yii::$app->request->isAjax?
			$this->renderAjax( '/soft/_search_by_name_to_update',
			[
				'addItems'=>$name,
				'items'=>$items,
				'modalParent' => '#modal_form_loader'
			]):
			$this->render('/soft/_search_by_name_to_update',
			[
				'addItems'=>$name,
				'items'=>$items,
			]);
	}
	
	/**
	 * Acceptance test data for SelectUpdate.
	 *
	 * Тест пропущен: action требует обязательный параметр name и наличия данных ПО в БД.
	 * При пустой БД список будет пустым, но action всё равно вернёт 200 —
	 * тест можно заменить через getTestData()['full'] передав name='test'.
	 */
	public function testSelectUpdate(): array
	{
		$this->getTestData();
		return [[
			'name'     => 'default',
			'GET'      => ['name' => 'test'],
			'response' => 200,
		]];
	}
	/**
	 * Отображает страницу загрузок (uploads) для записи ПО.
	 *
	 * GET: id (int) — идентификатор ПО.
	 *
	 * @param int $id Идентификатор ПО
	 * @return string HTML страницы загрузок
	 * @throws NotFoundHttpException если ПО не найдено
	 */
	public function actionUploads(int $id)
	{
		$model = $this->findModel($id);
		return $this->render('uploads', [
			'model' => $model,
		]);
	}
	
	/**
	 * Acceptance test data for Uploads.
	 *
	 * Проверяет страницу загрузок для существующего ПО.
	 * GET: id из getTestData()['full'].
	 */
	public function testUploads(): array
	{
		$testData=$this->getTestData();
		
		return [[
			'name' => 'default',
			'GET' => ['id' => $testData['full']->id],
			'response' => 200,
		]];
	}
	
	/**
	 * AJAX: генерирует описание ПО через LLM (OpenAI API).
	 *
	 * Принимает POST-параметры, формирует запрос к LlmClient::generateSoftwareDescription,
	 * постобрабатывает результат (заменяет «программное обеспечение» на «ПО», формирует comment).
	 * Ответ: JSON с ключами success/data или error.
	 *
	 * POST:
	 *   name (string) — наименование ПО.
	 *   manufacturer (int) — ID производителя (используется для получения имени через Manufacturers).
	 *
	 * @return array JSON-ответ с результатом генерации или сообщением об ошибке
	 */
	public function actionGenerateDescription()
	{
		Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
		
		$name = Yii::$app->request->post('name');
		$manufacturer = Yii::$app->request->post('manufacturer');
		
		if (!$name) {
			return ['error' => 'Не указано имя ПО'];
		}
		
		if (!$manufacturer) {
			return ['error' => 'Не указан разработчик'];
		}
		
		$vendor=\app\models\Manufacturers::findOne($manufacturer);

		// LLM-провайдер может быть не сконфигурирован (нет ключей OpenAI/GigaChat) —
		// например в CI. Тогда отдаём ошибку в JSON с HTTP 200, а не падаем 500
		// при создании LlmClient (см. контракт в testGenerateDescription).
		if (!LlmClient::available()) {
			return ['error' => 'LLM-провайдеры недоступны'];
		}

		$generator = new LlmClient();
		$result = $generator->generateSoftwareDescription($vendor->name.' '.$name);
		
		if (!$result || !is_array($result)) {
			return ['error' => 'Не удалось получить описание'];
		}
		
		$result['comment']= preg_replace('/программное\s+обеспечение/ui', 'ПО',
				preg_replace('/.$/','', $result['short']).', '
			.$result['cost']
			.' ('.$result['license'].')'
		);
		
		return ['success' => true, 'data' => $result];
	}	
	/**
	 * Acceptance test data for GenerateDescription.
	 *
	 * Проверяет HTTP 200 при валидных POST-параметрах. Тест зависит от доступности
	 * LLM API (OpenAI): при недоступном API action вернёт JSON с ключом error,
	 * но HTTP-статус будет 200 — это считается успехом на уровне acceptance-теста.
	 * POST: name='Test', manufacturer=1.
	 */
	public function testGenerateDescription(): array
	{
		return [[
			'name' => 'default',
			'POST' => ['name' => 'Test', 'manufacturer' => 1],
			'response' => 200,
		]];
	}
	
	public $modelClass=Soft::class;

    
}
