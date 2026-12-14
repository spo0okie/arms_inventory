-- Примеры для существующих функций, которые требуют разных состояний или связанных записей.
SET NAMES utf8mb4;
SET time_zone = '+00:00';
START TRANSACTION;

-- Увольнение по кадрам уже произошло. Только у первого сотрудника отсрочка действует.
-- Нет учётных данных для входа. У сотрудника 11 из этапа 05 отсрочки нет вообще.
DELETE FROM users_history WHERE master_id IN (9600,9601);
DELETE FROM users WHERE id IN (9600,9601);
INSERT INTO users (id,Ename,org_id,Orgeh,Persg,Uvolen,resign_date,resign_defer,resign_defer_until,nosync,updated_at,updated_by) VALUES
(9600,'Демидов Пример Первый',1,2,1,1,'30.04.2026',1,NULL,1,'2026-04-30 10:00:00','admin'),
(9601,'Демидова Пример Вторая',1,2,1,1,'30.04.2026',1,'2026-05-31',1,'2026-04-30 10:00:00','admin');
INSERT INTO users_history (id,master_id,Ename,org_id,Orgeh,Persg,Uvolen,resign_date,resign_defer,resign_defer_until,nosync,updated_at,updated_by,changed_attributes)
SELECT id,id,Ename,org_id,Orgeh,Persg,Uvolen,resign_date,resign_defer,resign_defer_until,nosync,updated_at,updated_by,'Uvolen,resign_date,resign_defer,resign_defer_until'
FROM users WHERE id IN (9600,9601);

-- Технический адрес присутствует в исходных данных, но не участвует в связях ОС и поиске.
UPDATE comps SET ip_ignore='192.168.0.1',updated_at='2026-10-12 09:00:00',updated_by='admin' WHERE id=13;
DELETE FROM ips_in_comps WHERE comps_id=13 AND ips_id=15;
UPDATE sandboxes SET network_accessible=1,updated_at='2026-10-12 09:00:00',updated_by='admin' WHERE id=2;

-- Возврат двух метров из выданных десяти. Остаток партии 2 равен 300 - 10 + 2 = 292.
DELETE FROM materials_usages_history WHERE master_id=9600;
DELETE FROM materials_usages WHERE id=9600;
INSERT INTO materials_usages (id,materials_id,count,date,techs_id,comment,updated_at,updated_by)
VALUES (9600,2,-2,'2025-05-26',41,'Возврат остатка кабеля после прокладки','2025-05-26 10:00:00','admin');
INSERT INTO materials_usages_history (id,master_id,materials_id,count,date,techs_id,comment,updated_at,updated_by,changed_attributes)
SELECT id,id,materials_id,count,date,techs_id,comment,updated_at,updated_by,'materials_id,count,date,techs_id,comment'
FROM materials_usages WHERE id=9600;

-- В расписании 8 две ОС с одинаковым набором разрешений составляют группу.
-- Оставшиеся ACL того же расписания показывают независимые разрешения.
DELETE FROM users_in_aces WHERE aces_id=9600;
DELETE FROM access_in_aces WHERE aces_id=9600;
DELETE FROM aces WHERE id=9600;
DELETE FROM acls WHERE id=9600;
INSERT INTO acls (id,schedules_id,comps_id,comment,notepad,updated_at,updated_by)
SELECT 9600,schedules_id,5,comment,notepad,'2026-10-12 09:00:00','admin' FROM acls WHERE id=3;
INSERT INTO aces (id,acls_id,name,comment,notepad,ips,is_forward,updated_at,updated_by)
SELECT 9600,9600,name,comment,notepad,ips,is_forward,'2026-10-12 09:00:00','admin' FROM aces WHERE id=3;
INSERT INTO users_in_aces (id,users_id,aces_id) SELECT 9600,users_id,9600 FROM users_in_aces WHERE aces_id=3;
INSERT INTO access_in_aces (id,access_types_id,aces_id,ip_params)
SELECT 9600,access_types_id,9600,ip_params FROM access_in_aces WHERE aces_id=3;

-- План поставки существует до оплаты. Счета 3 и 4 показывают следующие состояния.
DELETE FROM contracts_history WHERE master_id=9800;
DELETE FROM contracts WHERE id=9800;
INSERT INTO contracts (id,parent_id,name,date,state_id,total,charge,currency_id,pay_id,techs_delivery,updated_at,updated_by)
VALUES (9800,1,'Учебный счёт на два маршрутизатора','2026-10-12',5,24400,4400,1,'DEMO-9800',2,'2026-10-12 10:00:00','admin');
INSERT INTO contracts_history (id,master_id,parent_id,name,date,state_id,total,charge,currency_id,pay_id,techs_delivery,updated_at,updated_by,changed_attributes)
SELECT id,id,parent_id,name,date,state_id,total,charge,currency_id,pay_id,techs_delivery,updated_at,updated_by,'parent_id,name,date,state_id,total,charge,pay_id,techs_delivery'
FROM contracts WHERE id=9800;

-- На ОС 17 требование к резервному копированию обеспечено работой, обычное требование остаётся открытым.
DELETE FROM maintenance_reqs_in_comps WHERE reqs_id=9800;
DELETE FROM maintenance_reqs_history WHERE master_id=9800;
DELETE FROM maintenance_reqs WHERE id=9800;
INSERT INTO maintenance_reqs (id,name,description,is_backup,spread_comps,spread_techs,archived,updated_at,updated_by)
VALUES (9800,'Проверка свободного места','Еженедельно проверить остаток места на системном диске.',0,1,0,0,'2026-10-12 10:00:00','admin');
INSERT INTO maintenance_reqs_in_comps (id,reqs_id,comps_id) VALUES (9800,9800,17);
INSERT INTO maintenance_reqs_history (id,master_id,name,description,is_backup,spread_comps,spread_techs,archived,comps_ids,updated_at,updated_by,changed_attributes)
SELECT id,id,name,description,is_backup,spread_comps,spread_techs,archived,'17',updated_at,updated_by,'name,description,is_backup,comps_ids'
FROM maintenance_reqs WHERE id=9800;
UPDATE lic_groups_in_comps SET comment='Назначение на сервер приложений 1С',updated_at='2026-10-12 10:00:00',updated_by=1
WHERE id=1 AND lic_groups_id=25 AND comps_id=17;
COMMIT;
