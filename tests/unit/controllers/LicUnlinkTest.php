<?php

namespace tests\unit\controllers;

use app\generation\ModelFactory;
use app\models\LicGroups;
use app\models\LicItems;
use app\models\LicKeys;
use app\models\links\LicLinks;
use app\models\Soft;
use app\models\Users;
use Codeception\Test\Unit;
use Yii;
use yii\helpers\Url;
use yii\web\BadRequestHttpException;
use yii\web\Response;

/** Проверяет фактические адреса отвязки и сохранность остальных назначений лицензии. */
class LicUnlinkTest extends Unit
{
	private $transaction;
	private $controller;
	private $response;

	/** Фабрика и обработчик работают в одной откатываемой транзакции. */
	protected function _before()
	{
		$this->transaction=Yii::$app->db->beginTransaction();
		$this->controller=Yii::$app->controller;
		$this->response=Yii::$app->response;
		Yii::$app->set('response',new Response());
	}

	/** Восстанавливает окружение, включая заголовки редиректа. */
	protected function _after()
	{
		Yii::$app->controller=$this->controller;
		Yii::$app->set('response',$this->response);
		$this->transaction->rollBack();
	}

	/** Все сочетания вида лицензии и объекта из общего шаблона вкладок. */
	public static function links(): iterable
	{
		foreach (LicLinks::$licTypes as $lic) {
			foreach (LicLinks::$objTypes as $obj) yield "$lic-$obj"=>[$lic,$obj];
		}
	}

	/**
	 * Удаляется только указанная пара. Вторая привязка и её комментарий остаются на месте.
	 * @dataProvider links
	 */
	public function testGridLink(string $lic, string $obj): void
	{
		$class='app\\models\\links\\'.LicLinks::linksClassName($lic,$obj);
		$modelClass='app\\models\\'.$class::licClass();
		$targetClass='app\\models\\'.$class::objClass();
		$target=ModelFactory::create($targetClass,['empty'=>true]);
		$other=ModelFactory::create($targetClass,['empty'=>true]);
		$model=ModelFactory::create($modelClass,['empty'=>true,'overrides'=>[
			$obj.'_ids'=>[$target->id,$other->id], 'linkComment'=>'Привязка',
		]]);
		[$link]=$class::findLinks($model->id,$target->id);
		[$keep]=$class::findLinks($model->id,$other->id);
		$columns=require Yii::getAlias('@app/views/lic-links/columns.php');
		$dom=new \DOMDocument();
		$dom->loadHTML($columns['unlink']['value']($link),LIBXML_NOERROR|LIBXML_NOWARNING);
		$a=$dom->getElementsByTagName('a')->item(0);
		$url=$a->getAttribute('href');
		parse_str(parse_url($url,PHP_URL_QUERY),$params);
		[$controller,$name]=Yii::$app->createController("lic-$lic/unlink");
		Yii::$app->controller=$controller;
		$action=$controller->createAction($name);
		$this->assertNotNull($action,$url);
		$this->assertSame(Url::to(["/lic-$lic/unlink",'id'=>$model->id,$obj.'_id'=>$target->id]),$url);
		$this->assertSame('post',$a->getAttribute('data-method'));
		$this->assertNotEmpty($a->getAttribute('data-confirm'));
		$this->assertSame(['POST'],$controller->behaviors()['verbs']['actions']['unlink']);

		// Параметры берём из реальной ссылки. Сам объект и лицензия не удаляются.
		$response=$action->runWithParams($params);
		$this->assertSame(302,$response->statusCode);
		$this->assertSame(Url::to(["/lic-$lic/view",'id'=>$model->id],true),$response->headers->get('Location'));
		$this->assertNull($class::findOne($link->id));
		$this->assertSame($keep->attributes,$class::findOne($keep->id)->attributes);
		$this->assertNotNull($targetClass::findOne($target->id));
		$this->assertNotNull($modelClass::findOne($model->id));
		// Повторная отправка старой формы безопасна для оставшегося назначения.
		$this->assertSame(302,$action->runWithParams($params)->statusCode);
		$this->assertSame($keep->attributes,$class::findOne($keep->id)->attributes);
	}

	/** У ПО есть прямая связь только с группой. */
	public function testGroupSoftware(): void
	{
		$product=ModelFactory::create(Soft::class,['empty'=>true]);
		$group=ModelFactory::create(LicGroups::class,['empty'=>true,'overrides'=>['soft_ids'=>[$product->id]]]);
		[$controller]=Yii::$app->createController('lic-groups/unlink');
		Yii::$app->controller=$controller;
		$this->assertContains($product->id,LicGroups::findOne($group->id)->soft_ids);
		$controller->actionUnlink($group->id,soft_id:$product->id);
		$this->assertEmpty(LicGroups::findOne($group->id)->soft_ids);
	}

	/** Неполный или неоднозначный запрос не должен менять сразу несколько связей. */
	public function testInvalidTarget(): void
	{
		$user=ModelFactory::create(Users::class,['empty'=>true]);
		foreach ([LicKeys::class=>'keys',LicItems::class=>'items',LicGroups::class=>'groups'] as $class=>$lic) {
			$model=ModelFactory::create($class,['empty'=>true,'overrides'=>['users_ids'=>[$user->id]]]);
			[$controller]=Yii::$app->createController("lic-$lic/unlink");
			Yii::$app->controller=$controller;
			$invalid=[[],['users_id'=>$user->id,'arms_id'=>1]];
			if ($class!==LicGroups::class) $invalid[]=['soft_id'=>1];
			foreach ($invalid as $params) {
				try {
					$controller->actionUnlink($model->id,...$params);
					$this->fail('Нужно однозначно определить привязку');
				} catch (BadRequestHttpException $e) {
					$this->assertContains($user->id,$class::findOne($model->id)->users_ids);
				}
			}
		}
	}
}
