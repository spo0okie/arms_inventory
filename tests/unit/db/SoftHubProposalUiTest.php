<?php

namespace tests\unit\db;

use app\components\softHub\{Catalog, Identity};
use app\controllers\SoftHubProposalController;
use Codeception\Test\Unit;
use Yii;
use yii\helpers\Url;
use yii\web\{UrlManager, View};

/** Проверка маршрутов и шаблонов без сетевого обмена. */
final class SoftHubProposalUiTest extends Unit
{
	/** На хабе редактор не получает ни журнал, ни право решения при отключённом общем RBAC. */
	public function testRoles(): void
	{
		$app = Yii::$app;
		$transaction = $app->db->beginTransaction();
		try {
			$controller = new SoftHubProposalController('soft-hub-proposal', $app);
			$behavior = $controller->behaviors();
			$this->assertSame(['POST'], $behavior['verbs']['actions']['send']);
			$this->assertSame(['POST'], $behavior['verbs']['actions']['decide']);
			[$admin,$editor,$software] = $behavior['access']['rules'];
			$this->assertSame(['admin'], $admin['permissions']);
			$this->assertContains('decide', $admin['actions']);
			$this->assertSame(['edit'], $editor['permissions']);
			$this->assertSame(['edit-soft'], $software['permissions']);
			$site = Identity::initialize($app->db, 'client', Identity::generate());
			$this->assertFalse($editor['matchCallback']());
			$app->db->createCommand()->update('soft_hub_installations', ['revision'=>str_repeat('a',64)], ['id'=>1])->execute();
			foreach ([$editor,$software] as $rule) {
				$this->assertTrue($rule['matchCallback']());
				$this->assertNotContains('decide', $rule['actions']);
			}
			$app->db->createCommand()->update('soft_hub_installations', ['hub_uuid'=>$site['uuid']], ['id'=>1])->execute();
			$this->assertFalse($editor['matchCallback']());
			$this->assertFalse($software['matchCallback']());
		} finally {
			$transaction->rollBack();
		}
	}

	/** Предпросмотр, явная передача, частичное утверждение и отдельный маршрут слияния. */
	public function testViews(): void
	{
		$app = Yii::$app;
		$previous = $app->controller;
		$manager = Url::$urlManager;
		try {
			$controller = $app->controller = new SoftHubProposalController('soft-hub-proposal', $app);
			$controller->view = new View();
			Url::$urlManager = new UrlManager(['scriptUrl'=>'/index-test.php']);
			$preview = [
				'uuid'=>Identity::generate(),'base_revision'=>str_repeat('b', 64),'kind'=>'ai','target_uuid'=>null,
				'fields'=>['comment'=>'<новое>','descr'=>'Reader Lite'],'before'=>['comment'=>'Исходное','descr'=>'Reader'],
			];
			$create = $controller->renderPartial('create', [
				'id'=>9400,'target'=>null,'preview'=>$preview,
				'values'=>$preview['fields'] + ['notepad'=>'PRIVATE','items'=>'','additional'=>'','links'=>''],
			]);
			$this->assertStringContainsString('Сохранить локальный черновик', $create);
			$this->assertStringContainsString(Catalog::hash($preview), $create);
			$this->assertStringNotContainsString('PRIVATE', $create);
			$this->assertStringNotContainsString('Soft[notepad]', $create);
			$this->assertStringNotContainsString('>Отправить<', $create);
			$row = [
				'proposal_id'=>Identity::generate(), 'source_uuid'=>Identity::generate(), 'author'=>'user:1',
				'payload'=>array_diff_key($preview, ['before'=>true]), 'before'=>$preview['before'],
				'accepted'=>[], 'reason'=>null, 'reviewer'=>null, 'local_id'=>9400, 'target_id'=>null,
				'created_at'=>'2026-12-26 10:00:00', 'state'=>'draft',
			];
			$render = static fn(bool $hub, array $row)=>$controller->renderPartial('index', [
				'id'=>null,'hub'=>$hub,'rows'=>[$row],'page'=>1,'hasNext'=>false,
			]);
			$client = $render(false, $row);
			$this->assertStringContainsString('>Отправить<', $client);
			$this->assertStringNotContainsString('accepted[]', $client);
			$row['state'] = 'approved';
			$row['published_number'] = 7;
			$approved = $render(false, $row);
			$this->assertStringContainsString('Запросить решение', $approved);
			$this->assertStringContainsString('Выпуск №7', $approved);
			$row['state'] = 'applied';
			$this->assertStringNotContainsString('Запросить решение', $render(false, $row));
			$row['published_number'] = null;
			$row['state'] = 'pending';
			$this->assertStringContainsString('Запросить решение', $render(false, $row));
			$hub = $render(true, $row);
			$this->assertStringContainsString('&lt;новое&gt;', $hub);
			$this->assertStringContainsString('Исходное', $hub);
			$this->assertSame(2, substr_count($hub, 'name="accepted[]"'));
			$this->assertStringContainsString('Утвердить отмеченные поля', $hub);
			$row['payload']['kind'] = 'merge';
			$row['payload']['fields'] = [];
			$row['payload']['target_uuid'] = Identity::generate();
			$row['target_id'] = 9401;
			$merge = $render(true, $row);
			$this->assertStringNotContainsString('Утвердить отмеченные поля', $merge);
			$this->assertStringContainsString('Перейти к проверке слияния', $merge);
			$this->assertStringContainsString('Отклонить предложение', $merge);
		} finally {
			$app->controller = $previous;
			Url::$urlManager = $manager;
		}
	}

	/** Сотня более свежих предложений не скрывает ожидающую решения запись. */
	public function testOlderPendingPage(): void
	{
		$app = Yii::$app;
		$transaction = $app->db->beginTransaction();
		$previous = $app->controller;
		$manager = Url::$urlManager;
		try {
			$site = Identity::initialize($app->db, 'hub');
			$source = Identity::generate();
			$uuid = Catalog::load($app->db)['soft'][9400]['uuid'];
			$rows = [];
			for ($i = 1; $i <= 101; $i++) {
				$id = sprintf('00000000-0000-4000-8000-%012d', $i);
				$payload = [
					'uuid'=>$uuid,'base_revision'=>str_repeat('c',64),'kind'=>'manual','target_uuid'=>null,
					'fields'=>['descr'=>'Reader Lite'],'proposal_id'=>$id,'hub_uuid'=>$site['uuid'],
				];
				$rows[] = [$id,$source,json_encode($payload, JSON_THROW_ON_ERROR),'{"descr":"Reader"}','installation',
					$i === 101 ? 'pending' : 'rejected','[]','2026-12-26 10:00:00'];
			}
			$app->db->createCommand()->batchInsert('soft_hub_proposals',
				['proposal_id','source_uuid','payload','before','author','state','accepted','created_at'], $rows)->execute();
			$controller = $app->controller = new SoftHubProposalController('soft-hub-proposal', $app);
			$controller->view = new View();
			$controller->layout = false;
			Url::$urlManager = new UrlManager(['scriptUrl'=>'/index-test.php']);
			$first = $controller->actionIndex();
			$this->assertStringContainsString('Следующая', $first);
			$this->assertStringNotContainsString($id, $first);
			$last = $controller->actionIndex(null, 6);
			$this->assertStringContainsString($id, $last);
			$this->assertStringContainsString('Утвердить отмеченные поля', $last);
			$this->assertStringContainsString('Предыдущая', $last);
			$this->assertStringNotContainsString('Следующая', $last);
		} finally {
			$transaction->rollBack();
			$app->controller = $previous;
			Url::$urlManager = $manager;
		}
	}
}
