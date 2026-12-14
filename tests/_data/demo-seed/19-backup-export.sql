-- Примеры конфигурации для yii backup. Экспорт читает только метаданные.
-- Пути вымышлены. Скрипт не выполняет резервное копирование.
SET NAMES utf8mb4;
SET time_zone = '+00:00';
START TRANSACTION;
SET @stamp='2026-10-12 11:00:00';
DELETE FROM maintenance_reqs_in_jobs WHERE jobs_id IN (9900,9901);
DELETE FROM maintenance_jobs_history WHERE master_id IN (9900,9901);
DELETE FROM maintenance_jobs WHERE id IN (9900,9901);
DELETE FROM maintenance_reqs_history WHERE master_id=9900;
DELETE FROM maintenance_reqs WHERE id=9900;

INSERT INTO maintenance_reqs (id,name,description,is_backup,spread_comps,spread_techs,archived,external_links,updated_at,updated_by)
VALUES (9900,'DemoLab GFS','Сохранять 7 ежедневных и 3 ежемесячные копии.',1,0,0,0,
 '{"backup":{"gfs":{"days":7,"weeks":0,"months":3,"years":0}}}',@stamp,'admin');

-- Источник файловой работы вложен в корень задания на ленту.
INSERT INTO maintenance_jobs (id,name,description,archived,external_links,updated_at,updated_by) VALUES
(9900,'DemoLab Files','Файловые копии документов DemoLab без временных файлов.',0,
 JSON_OBJECT('backup',JSON_OBJECT('mechanism','file','source','X:\\DemoLab\\Docs\\Server01\\daily','excludeExtensions',JSON_ARRAY('tmp'))),@stamp,'admin'),
(9901,'DemoLab Tape','Перенос файловых копий DemoLab на ленту.',0,
 JSON_OBJECT('backup',JSON_OBJECT('mechanism','tape','source','X:\\DemoLab')), @stamp,'admin');
INSERT INTO maintenance_reqs_in_jobs (id,reqs_id,jobs_id) VALUES (9900,9900,9900),(9901,9900,9901);

INSERT INTO maintenance_reqs_history (id,master_id,name,description,is_backup,spread_comps,spread_techs,archived,jobs_ids,updated_at,updated_by,changed_attributes)
SELECT id,id,name,description,is_backup,spread_comps,spread_techs,archived,'9900,9901',updated_at,updated_by,'name,description,is_backup,jobs_ids'
FROM maintenance_reqs WHERE id=9900;
INSERT INTO maintenance_jobs_history (id,master_id,name,description,archived,reqs_ids,updated_at,updated_by,changed_attributes)
SELECT id,id,name,description,archived,'9900',updated_at,updated_by,'name,description,reqs_ids'
FROM maintenance_jobs WHERE id IN (9900,9901);
COMMIT;
