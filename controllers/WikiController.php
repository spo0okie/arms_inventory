<?php

namespace app\controllers;

use app\helpers\InventoryLinkHelper;
use app\helpers\StringHelper;
use app\helpers\WikiHelper;
use app\helpers\WikiLinksScanner;
use app\models\ui\WikiCache;
use app\models\Users;
use Yii;
use yii\filters\auth\HttpBasicAuth;
use yii\web\Controller;
use yii\filters\VerbFilter;
use yii\helpers\HtmlPurifier;

class WikiController extends Controller
{
	/**
	 * Карта доступа с какими полномочиями, что можно делать
	 * @return array
	 */
	public function accessMap() {
		return [
			// У редактора могут быть только предметные права. Доступ к каждой цели проверяет хелпер.
			ArmsBaseController::PERM_AUTHENTICATED=>['preview-markdown'],
			ArmsBaseController::PERM_VIEW=>[
				'page',
				'render-field',
				'preview-markdown',
				'invalidate-page',
				'tooltip-css',
			],
			//отчет по всей инвентаризации сразу (в обход прав на отдельные модели)
			'admin'=>[
				'links',
			],
		];
	}


	/** Предпросмотр повторяет вывод Markdown в карточке и фильтрацию HTML редактором Kartik. */
	public function actionPreviewMarkdown(): \yii\web\Response
	{
		$source = Yii::$app->request->post('source', '');
		$html = is_string($source) && $source !== ''
			? InventoryLinkHelper::renderText($source, markdown: true)
			: Yii::$app->request->post('nullMsg', '');
		return $this->asJson(HtmlPurifier::process(is_string($html) ? $html : ''));
	}

	/** Возвращает текущие стили карточек для внешней вики. */
	public function actionTooltipCss()
	{
		$response = Yii::$app->response;
		$response->format = \yii\web\Response::FORMAT_RAW;
		$response->headers->set('Content-Type', 'text/css; charset=UTF-8');
		return \app\helpers\WikiTooltipCss::render();
	}

    /**
     * @inheritdoc
     */
	public function behaviors()
	{
		$behaviors=[
			'verbs' => [
				'class' => VerbFilter::class,
				'actions' => [
					'preview-markdown' => ['POST'],
				],
			],
			'authenticator' => [
				'class' => HttpBasicAuth::class,
				'optional'=> ['*'],
				'auth' => function ($login, $password) {
					/** @var $user Users */
					$user = Users::find()->where(['Login' => $login])->one();
					if ($user && $user->validatePassword($password)) return $user;
					return null;
				},
			],
		];
		
		if (!empty(Yii::$app->params['useRBAC']))
			$behaviors['access']=ArmsBaseController::buildAccessRules($this->accessMap());
		
		return $behaviors;
	}


	/**
	 * Получает HTML-содержимое страницы wiki и возвращает его клиенту.
	 * Поддерживает два бэкенда: DokuWiki (через JSON-RPC) и Confluence (через REST API).
	 * Результат сохраняется в WikiCache (помечается как не валидный, чтобы сразу
	 * запросить актуальные данные при следующем обращении).
	 * При ошибке получения данных возвращает строку с описанием ошибки.
	 *
	 * GET-параметры:
	 * @param string $pageName  Идентификатор (путь) страницы в wiki
	 * @param string $api       Тип API-бэкенда: 'doku' (DokuWiki) или 'confluence'
	 *
	 * @return string  Отрендеренный HTML страницы или сообщение об ошибке
	 */
	public function actionPage($pageName,$api=WikiHelper::DOKUWIKI)
	{
		$page=[];
		if ($api=='doku')
			$page=WikiHelper::fetchJsonRpc('wiki.getPageHTML',['id'=>$pageName]);
		
		if ($api=='confluence')
			$page = WikiHelper::fetchConfluence($pageName);

		if ($page===false) return "Ошибка получения детального описания из Wiki";
		
		$parsed=WikiHelper::parseWikiHtml($page, WikiHelper::wikiUrl($api));
		
		$cache=WikiCache::fetchCache($pageName);
		$cache->data=$parsed;
		//$cache->dependencies ='|'.implode('|', WikiCache::extractDependencies($text)).'|';
		$cache->valid=0;	//по умолчанию кэш считаем не валидным.
		// т.е. он будет подгружен, но сразу запросит обновление данных из вики
		
		return $parsed;
	}
	

	/**
	 * Рендерит значение поля модели через DokuWiki и возвращает HTML.
	 * Загружает модель по классу и ID, берёт текст из указанного поля,
	 * отправляет на dokuwiki.render, исправляет ссылки и сохраняет результат в WikiCache.
	 * При ошибке рендеринга возвращает строку "Error rendering via dokuwiki".
	 *
	 * GET-параметры:
	 * @param string $class  Идентификатор класса модели (например, 'comps')
	 * @param int    $id     ID записи модели
	 * @param string $field  Имя атрибута модели с wiki-разметкой
	 *
	 * @return string  Отрендеренный HTML или строка с ошибкой
	 */
	public function actionRenderField($class,$id,$field)
	{
		
		$model=ArmsBaseController::findClassModel($class,$id);
		$text=$model->$field;
		
		//отправляем данные на рендер
		$page = WikiHelper::dokuwikiRender($text);
		if ($page===false) return "Error rendering via dokuwiki";
		//правим ссылки
		$parsed=WikiHelper::parseWikiHtml($page, Yii::$app->params['wikiUrl']);
		
		$cache=WikiCache::fetchCache(
			WikiCache::internalPath($class, $id, StringHelper::removeSuffix($field))
		);
		
		$cache->data=$parsed;
		$cache->dependencies ='|'.implode('|', WikiCache::extractDependencies($text)).'|';
		$cache->valid=1;
		
		$cache->save();
		return $parsed;
	}
	
	/**
	 * Отчет "куда инвентаризация ссылается в wiki" - обратные ссылки, которых
	 * не видит сама wiki (ее "Ссылки сюда" знает только про ссылки внутри wiki).
	 *
	 * Сканируются (см. WikiLinksScanner):
	 *  - поля с разметкой DokuWiki (params['textFields']) - вики-ссылки
	 *    [[namespace:страница]], включения {{page>...}} и URL на wiki в тексте;
	 *  - поля-списки ссылок (UrlsType, обычно links) - адреса страниц wiki;
	 *  - тексты включенных страниц wiki - рекурсивно, до depth уровней.
	 * Интервики-ссылки [[shortcut>страница]] ведут в другие wiki и показываются
	 * отдельным списком.
	 *
	 * GET-параметры:
	 * @param int $includes 1 - идти за включениями {{page>...}} (по умолчанию),
	 *                      0 - сканировать только сами поля (без запросов к wiki)
	 * @param int $nested   0 - только то, что написано в самой инвентаризации (по умолчанию),
	 *                      1 - учитывать и ссылки внутри включенных страниц (это ссылки
	 *                      самой wiki: одна такая размножается на все объекты, которые
	 *                      втягивают страницу-шаблон)
	 * @param int $depth    предельная глубина обхода включений
	 *
	 * @return string HTML отчета
	 */
	public function actionLinks($includes=1,$nested=0,$depth=3)
	{
		$scanner=new WikiLinksScanner();
		$scanner->followIncludes=(bool)$includes;
		$scanner->includeNested=(bool)$nested;
		$scanner->maxIncludeDepth=(int)$depth;

		$attributes=WikiLinksScanner::dokuwikiAttributes();
		$urlAttributes=WikiLinksScanner::urlAttributes();
		$scanner->scan($attributes,$urlAttributes);

		return $this->render('links',[
			'pages'=>$scanner->getWikiPages(),
			'interwiki'=>$scanner->getInterwiki(),
			'attributes'=>$attributes,
			'urlAttributes'=>$urlAttributes,
			'totals'=>$scanner->getTotals(),
			'failures'=>$scanner->getFailures(),
			'wikiUrl'=>$scanner->getWikiUrl(),
			'followIncludes'=>$scanner->followIncludes,
			'includeNested'=>$scanner->includeNested,
			'depth'=>$scanner->maxIncludeDepth,
		]);
	}

	/**
	 * Помечает кэш страницы wiki как устаревший (valid=0).
	 * Инвалидирует как саму страницу, так и все страницы, которые
	 * включают её через директиву {{page>...}} (зависимости).
	 * Используется как webhook-callback при обновлении страниц в DokuWiki.
	 *
	 * GET-параметры:
	 * @param string $pageName  Идентификатор (путь) страницы в wiki
	 *
	 * @return string  Сообщение о количестве инвалидированных записей кэша
	 */
	public function actionInvalidatePage($pageName)
	{
		$count=0;

		//основная страничка
		$page=WikiCache::find()
			->where(['page'=>$pageName])
			->one();
		
		if ($page) {
			$page->valid=0;
			$page->save();
			$count++;
		}
		
		//странички ссылающиеся на нее (через {{page>...}})
		$dependants=WikiCache::find()
			->where(['like','dependencies','|'.$pageName.'|'])
			->all();

		foreach ($dependants as $dependant) {
			$dependant->valid=0;
			$dependant->save();
			$count++;
		}
		
		return $count.' pages invalidated';
	}
}
