<?php

use app\models\SoftTagDecision;
use app\models\Tags;

/** Проверяет сценарии FEATURES.md сразу после импорта, пока тесты не изменили данные. */
(static function (): void {
	$db = Yii::$app->db;
	// Проверяем связи и разные состояния одного объекта, где одной строки недостаточно.
	$checks = [
		'Компоновка рабочего места' => 'SELECT COUNT(*)>=3 FROM techs WHERE arms_id=5',
		'Обе стороны стойки' => 'SELECT COUNT(DISTINCT installed_back)=2 FROM techs WHERE installed_id=18',
		'Агрегированные порты' => "SELECT 1 FROM ports WHERE techs_id=12 AND aggr='Po1' AND link_ports_id IS NOT NULL",
		'Стек' => 'SELECT 1 FROM techs a JOIN techs b ON a.ip=b.ip WHERE a.id=23 AND b.id=9001 AND b.ports_override IS NOT NULL',
		'Цветовые маркеры' => 'SELECT 1 FROM tech_types WHERE marker_id IS NOT NULL',
		'АРМ и ОС' => 'SELECT 1 FROM comps WHERE id=5 AND arm_id=5',
		'Архив' => 'SELECT 1 FROM comps WHERE id=9001 AND archived=1',
		'Песочницы' => 'SELECT COUNT(DISTINCT sandbox_id)=2 FROM comps WHERE id BETWEEN 9002 AND 9004',
		'Виртуальные машины' => 'SELECT COUNT(*)=2 FROM comps WHERE id IN (9005,9006) AND platform_id=9002',
		'Завершение сеансов' => 'SELECT COUNT(DISTINCT end_type)=3 FROM login_journal WHERE end_type IN (1,4,101) AND end_time IS NOT NULL',
		'Открытый сеанс' => 'SELECT 1 FROM login_journal WHERE id=9004 AND end_time IS NULL',
		'ПО на ОС' => 'SELECT 1 FROM soft_in_comps WHERE comp_id=9',
		'Продукт и компонент' => 'SELECT 1 FROM soft_components WHERE parent_id=9400 AND component_id=9401',
		'Списки ПО' => 'SELECT COUNT(DISTINCT list_id)=2 FROM soft_in_lists WHERE soft_id IN (9400,9401)',
		'Наследование тега' => 'SELECT COUNT(DISTINCT model_class)=2 FROM tags_links l JOIN tags t ON t.id=l.tag_id WHERE t.id=9401 AND t.inheritable=1 AND l.model_id=3',
		'История тега' => 'SELECT COUNT(*)>=2 FROM tags_history WHERE master_id=9400',
		'История правила' => 'SELECT COUNT(DISTINCT soft_ids)>=2 FROM soft_version_tag_rules_history WHERE master_id=9400',
		'История решения' => 'SELECT COUNT(DISTINCT status)>=2 FROM soft_tag_decisions_history WHERE master_id=9401',
		'Обновлённая ОС' => "SELECT 1 FROM soft_hits h JOIN comps c ON c.id=h.comp_id WHERE c.id=9403 AND h.soft_id=9400 AND h.hits LIKE '%2.4%'",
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
		'Срочная лицензия' => 'SELECT 1 FROM lic_items WHERE id=9001 AND active_to IS NOT NULL',
		'Назначения лицензии' => 'SELECT 1 FROM lic_items_in_comps c JOIN lic_items_in_users u USING (lic_items_id) WHERE c.lic_items_id=9002',
		'Ключ на ОС' => 'SELECT 1 FROM lic_keys_in_comps WHERE lic_keys_id=1 AND comps_id=3',
		'Правопреемство и платёж' => 'SELECT 1 FROM contracts WHERE id=9001 AND is_successor=1 AND parent_id=5 AND pay_id IS NOT NULL',
		'Поставка и расход' => 'SELECT 1 FROM contracts_in_materials c JOIN materials_usages u USING (materials_id) WHERE c.materials_id=9 AND u.techs_id=6',
		'Оповещения' => 'SELECT COUNT(DISTINCT id)=3 FROM notifications WHERE (id=9001 AND sent_at IS NOT NULL) OR (id=9003 AND sent_at IS NULL) OR (id=9004 AND last_error IS NOT NULL)',
		'Журнал интеграций' => "SELECT COUNT(DISTINCT result)=3 FROM integrations_log WHERE result IN ('ok','error','run')",
	];
	$missing = [];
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
