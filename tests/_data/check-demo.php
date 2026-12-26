<?php

use app\helpers\BackupExportHelper;
use app\models\SoftTagDecision;
use app\models\Tags;

/** Проверяет сценарии FEATURES.md сразу после импорта, пока тесты не изменили данные. */
(static function (): void {
	$db = Yii::$app->db;
	// Проверяем связи и разные состояния одного объекта, где одной строки недостаточно.
	$checks = [
		'Ссылки Markdown в описании сети' => "SELECT 1 FROM networks WHERE id=12 AND notepad LIKE '%{{inventory:service:6|сервис сети}}%`{{inventory:service:6}}`%'",
		'Ссылки из записной книжки VPN' => "SELECT 1 FROM services WHERE id=17 AND notebook LIKE '%{{inventory:service:6}}%{{inventory:service:14|внутренний DNS}}%'",
		'Компоновка рабочего места' => 'SELECT COUNT(*)>=3 FROM techs WHERE arms_id=5',
		'Обе стороны стойки' => 'SELECT COUNT(DISTINCT installed_back)=2 FROM techs WHERE installed_id=18',
		'Агрегированные порты' => "SELECT 1 FROM ports WHERE techs_id=12 AND aggr='Po1' AND link_ports_id IS NOT NULL",
		'Стек' => 'SELECT 1 FROM techs a JOIN techs b ON a.ip=b.ip WHERE a.id=23 AND b.id=9001 AND b.ports_override IS NOT NULL',
		'Цветовые маркеры' => 'SELECT 1 FROM tech_types WHERE marker_id IS NOT NULL',
		'АРМ и ОС' => 'SELECT 1 FROM comps WHERE id=5 AND arm_id=5',
		'Архив' => 'SELECT 1 FROM comps WHERE id=9001 AND archived=1',
		'Песочницы' => 'SELECT COUNT(DISTINCT sandbox_id)=2 FROM comps WHERE id BETWEEN 9002 AND 9004',
		'Доступность песочниц' => 'SELECT COUNT(*)=2 FROM sandboxes WHERE (id=1 AND network_accessible=0) OR (id=2 AND network_accessible=1)',
		'Исключённый IP' => "SELECT 1 FROM comps c WHERE c.id=13 AND c.ip_ignore='192.168.0.1' AND c.ip LIKE '%192.168.0.1%' AND NOT EXISTS (SELECT 1 FROM ips_in_comps i JOIN net_ips n ON n.id=i.ips_id WHERE i.comps_id=c.id AND n.text_addr=c.ip_ignore)",
		'Несколько сегментов одной ОС' => 'SELECT COUNT(DISTINCT n.segments_id)>=2 FROM ips_in_comps i JOIN net_ips a ON a.id=i.ips_id JOIN networks n ON n.id=a.networks_id WHERE i.comps_id=21',
		'Виртуальные машины' => 'SELECT COUNT(*)=2 FROM comps WHERE id IN (9005,9006) AND platform_id=9002',
		'Завершение сеансов' => 'SELECT COUNT(DISTINCT end_type)=3 FROM login_journal WHERE end_type IN (1,4,101) AND end_time IS NOT NULL',
		'Открытый сеанс' => 'SELECT 1 FROM login_journal WHERE id=9004 AND end_time IS NULL',
		'Чистая установка хаба' => 'SELECT NOT EXISTS(SELECT 1 FROM soft_hub_installations) AND NOT EXISTS(SELECT 1 FROM soft_hub_bindings) AND NOT EXISTS(SELECT 1 FROM soft_hub_imports)',
		'Нет решений и операций хаба' => 'SELECT NOT EXISTS(SELECT 1 FROM soft_hub_pairs) AND NOT EXISTS(SELECT 1 FROM soft_hub_merges) AND NOT EXISTS(SELECT 1 FROM soft_hub_proposals)',
		'Обмен ПО ещё не начат' => 'SELECT NOT EXISTS(SELECT 1 FROM soft_hub_push) AND NOT EXISTS(SELECT 1 FROM soft_hub_sent) AND NOT EXISTS(SELECT 1 FROM soft_hub_rates)
			AND NOT EXISTS(SELECT 1 FROM soft_hub_batches) AND NOT EXISTS(SELECT 1 FROM soft_hub_observations) AND NOT EXISTS(SELECT 1 FROM soft_hub_jobs)
			AND NOT EXISTS(SELECT 1 FROM soft_hub_releases) AND NOT EXISTS(SELECT 1 FROM soft_hub_errors)',
		'ПО на ОС' => 'SELECT 1 FROM soft_in_comps WHERE comp_id=9',
		'Продукт и компонент' => 'SELECT 1 FROM soft_components WHERE parent_id=9400 AND component_id=9401',
		'Списки ПО' => 'SELECT COUNT(DISTINCT list_id)=2 FROM soft_in_lists WHERE soft_id IN (9400,9401)',
		'Наследование тега' => 'SELECT COUNT(DISTINCT model_class)=2 FROM tags_links l JOIN tags t ON t.id=l.tag_id WHERE t.id=9401 AND t.inheritable=1 AND l.model_id=3',
		'История тега' => 'SELECT COUNT(*)>=2 FROM tags_history WHERE master_id=9400',
		'История правила' => 'SELECT COUNT(DISTINCT soft_ids)>=2 FROM soft_version_tag_rules_history WHERE master_id=9400',
		'История решения' => 'SELECT COUNT(DISTINCT status)>=2 FROM soft_tag_decisions_history WHERE master_id=9401',
		'Сохранённые назначения CVE' => "SELECT COUNT(*)=7 AND COUNT(DISTINCT h.comp_id)=3 FROM tags_links l JOIN soft_hits h ON h.id=l.model_id WHERE l.tag_id=9400 AND l.model_class='app\\\\models\\\\SoftHits'",
		'Обновлённая ОС' => "SELECT 1 FROM soft_hits h JOIN comps c ON c.id=h.comp_id WHERE c.id=9403 AND h.soft_id=9400 AND h.version='2.4'",
		'Обновление Reader в истории ОС' => "SELECT 1 FROM comps_history a JOIN comps_history b ON b.master_id=a.master_id
			WHERE a.master_id=9403 AND a.updated_at<b.updated_at AND b.changed_attributes='raw_soft'
			AND JSON_UNQUOTE(JSON_EXTRACT(a.raw_soft,'$.version'))='2.3'
			AND JSON_UNQUOTE(JSON_EXTRACT(b.raw_soft,'$.version'))='2.4'",
		'История сотрудника' => 'SELECT COUNT(*)>=2 FROM users_history WHERE master_id=3',
		'Отсутствия' => 'SELECT COUNT(DISTINCT source)>=3 AND COUNT(DISTINCT type)>=6 FROM absences',
		'Типовой доступ сервиса' => 'SELECT 1 FROM default_access_in_services WHERE services_id=17 AND ip_params IS NOT NULL',
		'Сеть, VLAN и L2-домен' => 'SELECT 1 FROM networks n JOIN net_vlans v ON v.id=n.vlan_id JOIN net_domains d ON d.id=v.domain_id WHERE n.id=12 AND n.segments_id IS NOT NULL',
		'Карта адресов' => "SELECT 1 FROM networks WHERE text_addr='10.20.75.0/24' AND archived=0",
		'Телефония' => 'SELECT 1 FROM org_phones WHERE services_id IS NOT NULL',
		'Зависимости сервиса' => 'SELECT COUNT(DISTINCT depends_id)=2 FROM services_depends WHERE service_id=17 AND depends_id IN (6,14)',
		'Связь подключения с сетью' => 'SELECT 1 FROM org_inets_in_networks',
		'Два адреса DNS' => 'SELECT COUNT(DISTINCT ips_id)=2 FROM dns_names_in_ips WHERE dns_names_id=9004',
		'Парковка DNS' => 'SELECT 1 FROM dns_names d LEFT JOIN dns_names_in_ips i ON d.id=i.dns_names_id WHERE d.id=9005 AND i.ips_id IS NULL',
		'История DNS' => 'SELECT COUNT(DISTINCT ip)>=2 FROM dns_names_history WHERE master_id=9004',
		'ACL сети' => 'SELECT 1 FROM acls WHERE id=9003 AND networks_id=4',
		'Проброс' => 'SELECT 1 FROM aces WHERE id=9100 AND is_forward=1',
		'Транзит' => 'SELECT COUNT(DISTINCT aces_id)=2 FROM aces_next_aces WHERE aces_id IN (9200,9201) AND next_aces_id=9202',
		'Матрица сегментов' => 'SELECT COUNT(DISTINCT segments_id)=2 FROM segments_in_aces WHERE aces_id IN (9300,9301)',
		'Исключение расписания' => 'SELECT 1 FROM schedules WHERE id=5 AND override_id=4',
		'Доступ по расписанию' => 'SELECT 1 FROM acls a JOIN schedules_entries e ON e.schedule_id=a.schedules_id WHERE a.schedules_id=6 AND a.comps_id=19',
		'Составной регламент' => 'SELECT 1 FROM maintenance_reqs_in_reqs WHERE reqs_id=2 AND includes_id=1',
		'Работы по регламенту' => 'SELECT 1 FROM maintenance_reqs_in_jobs WHERE reqs_id=1 AND jobs_id=1',
		'Дерево заданий резервного копирования' => 'SELECT COUNT(*)=2 FROM maintenance_jobs WHERE id IN (2,3) AND parent_id=1',
		'Перемещение партии' => 'SELECT 1 FROM materials a JOIN materials b ON b.parent_id=a.id WHERE a.id=3 AND b.id=4 AND a.places_id<>b.places_id AND a.count=b.count',
		'Возврат кабеля' => 'SELECT 1 FROM materials_usages WHERE materials_id=2 AND count=-2 AND techs_id=41',
		'Срочная лицензия' => 'SELECT 1 FROM lic_items WHERE id=9001 AND active_to IS NOT NULL',
		'Назначения лицензии' => 'SELECT 1 FROM lic_items_in_comps c JOIN lic_items_in_users u USING (lic_items_id) WHERE c.lic_items_id=9002',
		'Ключ на ОС' => 'SELECT 1 FROM lic_keys_in_comps WHERE lic_keys_id=1 AND comps_id=3',
		'Правопреемство и платёж' => 'SELECT 1 FROM contracts WHERE id=9001 AND is_successor=1 AND parent_id=5 AND pay_id IS NOT NULL',
		'Поставка и расход' => 'SELECT 1 FROM contracts_in_materials c JOIN materials_usages u USING (materials_id) WHERE c.materials_id=9 AND u.techs_id=6',
		'Оповещения' => 'SELECT COUNT(DISTINCT id)=3 FROM notifications WHERE (id=9001 AND sent_at IS NOT NULL) OR (id=9003 AND sent_at IS NULL) OR (id=9004 AND last_error IS NOT NULL)',
		'Журнал интеграций' => "SELECT COUNT(DISTINCT result)=3 FROM integrations_log WHERE result IN ('ok','error','run')",
	];
	$missing = [];
	// Пустая конфигурация экспорта допустима в рабочей БД, но не показывает функцию на DEMO.
	$jobs = BackupExportHelper::exportJobs(\app\models\MaintenanceJobs::findAll([9900,9901]));
	$policy = BackupExportHelper::retentionPolicy($jobs);
	$tapes = BackupExportHelper::tapeJobs($jobs);
	if (($policy[0]['retentionPolicy'] ?? []) != ['days'=>7, 'months'=>3]
		|| ($tapes[0]['folders'] ?? []) !== ['Docs\\Server01']) {
		$missing[] = 'Экспорт политики хранения и заданий на ленту';
	}
	// Проверяем результат расчёта в приложении, включая отрицательные движения.
	if (\app\models\Materials::findOne(2)?->rest != 292 || \app\models\Materials::findOne(3)?->rest !== 0) {
		$missing[] = 'Остатки после возврата и перемещения';
	}
	$server = \app\models\Comps::findOne(17);
	if (!$server || array_column($server->unsatisfiedMaintenanceReqs, 'id') != [9800]
		|| !$server->backupReqs || $server->unsatisfiedBackupReqs) {
		$missing[] = 'Обслуживание ОС отдельно от резервного копирования';
	}
	// Контроль поставки зависит и от статуса оплаты, и от фактического количества.
	$service = \app\models\Services::findOne(1);
	if ($service?->firstUnpaid !== '2026-10-12' || array_sum($service->totalUnpaid) != 24400) {
		$missing[] = 'Долг услуги по дочернему счёту';
	}
	foreach ([9800=>\app\models\Contracts::DELIVERY_PAYMENT_WAIT, 3=>\app\models\Contracts::DELIVERY_INCOMPLETE,
		4=>\app\models\Contracts::DELIVERY_COMPLETE, 1=>\app\models\Contracts::DELIVERY_NONE] as $id=>$state) {
		if (\app\models\Contracts::findOne($id)?->deliveryState !== $state) $missing[] = 'Поставка по документу ' . $id;
	}
	$deferred = \app\models\Users::findOne(9600);
	$expired = \app\models\Users::findOne(9601);
	if (!$deferred?->Uvolen || $deferred->resigned || !$expired?->resigned || !$expired->resign_defer) {
		$missing[] = 'Действующая и истёкшая отсрочки увольнения';
	}
	// Общая сигнатура разрешений должна объединять только две ОС из расписания 8.
	$resources = array_column(\app\models\Acls::findOne(3)?->groupMembers() ?? [], 'comps_id');
	sort($resources);
	if ($resources != [5,40]) $missing[] = 'Группа ресурсов временного доступа';

	// Наличие правила без совпавшего пакета не позволяет показать его в карточке тега.
	$packages = Tags::findOne(9700)?->taggedInstallations() ?? [];
	ksort($packages);
	if (array_keys($packages) !== range(9700,9704)) $missing[] = 'Ветки пакетов и ограничение по выпуску ОС';
	foreach (['semver','deb-full','rpm','debian','ubuntu'] as $offset=>$format) {
		$id = 9700 + $offset;
		$rule = \app\models\SoftVersionTagRule::findOne($id);
		$versions = $packages[$id][9700]['versions'] ?? [];
		$os = \app\models\Comps::findOne($id)?->os;
		if ($rule?->format !== $format || !$os || !$versions || !$rule->matches(reset($versions), $os)) {
			$missing[] = 'Сравнение версий ' . $format;
		}
	}
	$control = \app\models\Comps::findOne(9705);
	if (!$control || $control->raw_soft !== \app\models\Comps::findOne(9703)?->raw_soft) {
		$missing[] = 'Одинаковый пакет в Debian 12 и 13';
	}
	// Дочерние карточки должны получить родительский тег без прямой привязки.
	foreach ([\app\models\Services::findOne(4), \app\models\OrgStruct::findOne(9001)] as $child) {
		if (!in_array(9401, array_column($child?->tags ?? [], 'id'))) {
			$missing[] = 'Наследование тега «Инфраструктура»';
			break;
		}
	}
	// Одноимённые клоны в разных окружениях не должны попадать в список дублей.
	$duplicates = \app\models\Comps::dupeIds();
	if (array_diff([9500,9501], $duplicates) || array_intersect([9002,9003,9004], $duplicates)) {
		$missing[] = 'Дубли ОС внутри одной песочницы';
	}
	foreach ($checks as $name => $sql) {
		if (!$db->createCommand($sql)->queryScalar()) $missing[] = $name;
	}

	// Решение действительно только для версии, которую нашло реальное правило маркировки.
	$tag = Tags::findOne(9400);
	$decisions = SoftTagDecision::forInstallations(['tag_id'=>9400]);
	$matches = $tag?->taggedInstallations() ?? [];
	$pending = $tag?->taggedInstallations(excludeProcessed: $decisions) ?? [];
	$statuses = [];
	foreach ($matches as $comp => $products) {
		foreach ($products as $soft => $product) {
			foreach ($product['versions'] as $version) {
				$statuses[] = $decisions[9400][$comp][$soft][$version]->status ?? SoftTagDecision::DEFAULT_STATUS;
			}
		}
	}
	if ($tag?->status_set !== 'vulnerability' || count($statuses) !== 7
		|| array_diff(array_keys(SoftTagDecision::STATUSES), $statuses)
		|| count($matches) !== 3 || isset($matches[9403]) || array_keys($pending) !== [9400]
		|| $pending[9400] !== $matches[9400]
		|| !isset($matches[9400][9400]['versions']['2.1'], $matches[9401][9400]['versions']['2.1'])
		|| isset($matches[9400][9400]['versions']['2.4'])) {
		$missing[] = 'DEMO-CVE-001: версии, статусы и исключение обработанных установок';
	}
	if ($missing) {
		throw new RuntimeException("В arms_demo.sql отсутствуют сценарии DEMO:\n" . implode("\n", $missing));
	}
})();
