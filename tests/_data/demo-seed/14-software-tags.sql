-- Учебный бюллетень. Названия, версии и решения вымышлены.
-- 9400: две уязвимые версии и исправленная. 9401: два принятых решения.
-- 9402: исключения. 9403: после обновления совпадений нет.
SET NAMES utf8mb4;
SET time_zone = '+00:00';
START TRANSACTION;

-- Удаляем только собственные примеры, в порядке от зависимостей к владельцам.
DELETE FROM soft_tag_decisions_history WHERE master_id BETWEEN 9400 AND 9404;
DELETE FROM soft_tag_decisions WHERE id BETWEEN 9400 AND 9404;
DELETE FROM soft_version_tag_rules_history WHERE master_id=9400;
DELETE FROM soft_version_tag_rule_products WHERE rule_id=9400;
DELETE FROM soft_version_tag_rules WHERE id=9400;
DELETE FROM tags_history WHERE master_id IN (9400,9401);
DELETE FROM tags_links WHERE tag_id=9400;
DELETE FROM tags_links WHERE id IN (9400,9401);
DELETE FROM tags WHERE id IN (9400,9401);
DELETE FROM soft_hits WHERE comp_id BETWEEN 9400 AND 9403;
DELETE FROM comps_history WHERE master_id=9403 AND id IN (9400,9401);
DELETE FROM comps WHERE id BETWEEN 9400 AND 9403;
DELETE FROM soft_components WHERE id=9400;
DELETE FROM soft WHERE id IN (9400,9401);
DELETE FROM manufacturers_dict WHERE id=9400;
DELETE FROM manufacturers WHERE id=9400;

SET @created='2026-12-10 08:00:00', @edited='2026-12-11 09:00:00', @done='2026-12-12 10:00:00';
INSERT INTO manufacturers (id,name,updated_at,updated_by,created_at,created_by)
VALUES (9400,'DemoLab',@created,'admin',@created,'admin');
INSERT INTO manufacturers_dict (id,word,manufacturers_id,updated_at,updated_by)
VALUES (9400,'DemoLab',9400,@created,'admin');
INSERT INTO soft (id,manufacturers_id,descr,items,comment,archived,updated_at,updated_by) VALUES
(9400,9400,'Reader','DemoLab Reader','Учебный просмотрщик документов',0,@created,'admin'),
(9401,9400,'Preview','DemoLab Preview','Компонент предварительного просмотра',0,@created,'admin');
INSERT INTO soft_components (id,component_id,parent_id) VALUES (9400,9401,9400);
-- В MyISAM удаление двух строк меняет их физический порядок при каждом повторе.
INSERT INTO soft_lists (id,name,descr) VALUES (9400,'soft_free','Бесплатное ПО'),(9401,'soft_ignore','Игнорируемое ПО')
ON DUPLICATE KEY UPDATE name=VALUES(name),descr=VALUES(descr);
INSERT INTO soft_in_lists (id,soft_id,list_id) VALUES (9400,9400,9400),(9401,9401,9401)
ON DUPLICATE KEY UPDATE soft_id=VALUES(soft_id),list_id=VALUES(list_id);

-- Отпечаток ОС и сохранённые результаты распознавания строим из одних версий.
INSERT INTO soft_hits (id,comp_id,soft_id,version) VALUES
(9706,9400,9401,'2.3'),(9707,9400,9400,'2.1'),(9708,9400,9400,'2.2'),(9709,9400,9400,'2.4'),
(9710,9401,9401,'2.2'),(9711,9401,9400,'2.1'),
(9712,9402,9401,'2.0'),(9713,9402,9401,'2.1'),(9714,9403,9400,'2.4');
UPDATE soft_hits h JOIN soft s ON s.id=h.soft_id
SET h.hits=JSON_ARRAY(JSON_OBJECT('string',s.items,'mask',s.items))
WHERE h.comp_id BETWEEN 9400 AND 9403;

INSERT INTO comps (id,domain_id,name,os,raw_soft,comment,updated_at,updated_by)
SELECT h.comp_id,1,CONCAT('DEMO-SW-',h.comp_id),'Windows 11',
 GROUP_CONCAT(JSON_OBJECT('publisher','DemoLab','name',s.items,'version',h.version)
              ORDER BY h.soft_id,h.id SEPARATOR ','),
 'Учебный пример проверки версий DemoLab',@done,'admin'
FROM soft_hits h JOIN soft s ON s.id=h.soft_id
WHERE h.comp_id BETWEEN 9400 AND 9403 GROUP BY h.comp_id;

-- В истории 9403 меняется только поле version единственного пакета.
INSERT INTO comps_history (id,master_id,domain_id,name,os,raw_soft,updated_at,updated_by,changed_attributes)
SELECT 9400,id,domain_id,name,os,JSON_SET(raw_soft,'$.version','2.3'),@edited,'admin','domain_id,name,os,raw_soft' FROM comps WHERE id=9403
UNION ALL
SELECT 9401,id,domain_id,name,os,raw_soft,@done,'admin','raw_soft' FROM comps WHERE id=9403;

INSERT INTO tags (id,name,slug,color,description,usage_count,inheritable,status_set,created_at,updated_at,updated_by) VALUES
(9400,'DEMO-CVE-001','demo-cve-001','#a52a38','Учебный пример. DemoLab Reader и Preview с 2.0 до 2.4, исключая 2.4. Бюллетень вымышлен.',7,0,'vulnerability',@created,@edited,'admin'),
(9401,'Инфраструктура','demo-infrastructure','#24587a','Наследование от управления сетью и отдела ИТ',2,1,NULL,@created,@created,'admin');
INSERT INTO tags_links (id,tag_id,model_class,model_id,created_at) VALUES
(9400,9401,'app\\models\\Services',3,@created),(9401,9401,'app\\models\\OrgStruct',3,@created);
INSERT INTO tags_history (id,master_id,name,slug,color,description,archived,inheritable,status_set,updated_at,updated_by,changed_attributes)
SELECT 9400,id,name,slug,color,'Учебный пример DemoLab',0,0,status_set,@created,'admin','name,slug,color,description,status_set' FROM tags WHERE id=9400;
INSERT INTO tags_history (id,master_id,name,slug,color,description,archived,inheritable,status_set,updated_at,updated_by,changed_attributes,services_ids,orgStructs_ids)
SELECT id+1,id,name,slug,color,description,archived,inheritable,status_set,updated_at,updated_by,
 IF(id=9400,'description','name,slug,color,description,inheritable,services_ids,orgStructs_ids'),IF(id=9401,'3',NULL),IF(id=9401,'3',NULL)
FROM tags WHERE id IN (9400,9401);

INSERT INTO soft_version_tag_rules (id,tag_id,format,conditions,updated_at,updated_by)
VALUES (9400,9400,'numeric','{"full":{"op":"range","lowerOp":">=","value":"2.0","upperOp":"<","end":"2.4"}}',@edited,'admin');
INSERT INTO soft_version_tag_rule_products (rule_id,soft_id) VALUES (9400,9400),(9400,9401);
INSERT INTO soft_version_tag_rules_history (id,master_id,tag_id,format,conditions,soft_ids,updated_at,updated_by,changed_attributes)
SELECT 9400,id,tag_id,format,conditions,'9400',@created,'admin','tag_id,format,conditions,soft_ids' FROM soft_version_tag_rules WHERE id=9400;
INSERT INTO soft_version_tag_rules_history (id,master_id,tag_id,format,conditions,soft_ids,updated_at,updated_by,changed_attributes)
SELECT 9401,id,tag_id,format,conditions,'9400,9401',@edited,'admin','soft_ids' FROM soft_version_tag_rules WHERE id=9400;

-- У Reader 2.1 на первом узле решения нет. Статус «Не обработано» вычисляет приложение.
INSERT INTO soft_tag_decisions (id,tag_id,comp_id,soft_id,version,status,comment,created_at,updated_at,updated_by) VALUES
(9400,9400,9400,9400,'2.2','in_progress','Обновление запланировано на окно обслуживания.',@edited,@edited,'admin'),
(9401,9400,9401,9400,'2.1','mitigated','Отключён автоматический просмотр документов.',@edited,@done,'admin'),
(9402,9400,9401,9401,'2.2','accepted','Владелец учебного стенда принял остаточный риск.',@edited,@done,'admin'),
(9403,9400,9402,9401,'2.0','false_positive','Версия в реестре устарела. Проверена установленная сборка.',@edited,@done,'admin'),
(9404,9400,9402,9401,'2.1','not_applicable','Компонент установлен без обработчика документов.',@edited,@done,'admin');
INSERT INTO soft_tag_decisions_history (id,master_id,tag_id,comp_id,soft_id,version,status,comment,updated_at,updated_by,changed_attributes)
SELECT 9400,id,tag_id,comp_id,soft_id,version,'in_progress','Проверяем настройки просмотра.',@edited,'admin','tag_id,comp_id,soft_id,version,status,comment'
FROM soft_tag_decisions WHERE id=9401;
INSERT INTO soft_tag_decisions_history (id,master_id,tag_id,comp_id,soft_id,version,status,comment,updated_at,updated_by,changed_attributes)
SELECT id+1,id,tag_id,comp_id,soft_id,version,status,comment,updated_at,updated_by,
 IF(id=9401,'status,comment','tag_id,comp_id,soft_id,version,status,comment')
FROM soft_tag_decisions WHERE id BETWEEN 9400 AND 9404;
INSERT INTO tags_links (id,tag_id,model_class,model_id,created_at)
SELECT 9401+ROW_NUMBER() OVER (ORDER BY id),9400,'app\\models\\SoftHits',id,@done
FROM soft_hits WHERE comp_id BETWEEN 9400 AND 9403 AND version<>'2.4';
COMMIT;
