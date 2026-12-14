-- Дополняет DNS-имя из этапа 10 и сеансы из этапа 09.
SET NAMES utf8mb4;
SET time_zone = '+00:00';
START TRANSACTION;

-- Имя VPN получило второй адрес. Последний снимок совпадает с текущей карточкой.
DELETE FROM dns_names_history WHERE id IN (9400,9401);
INSERT INTO dns_names_history (id,master_id,domain_id,host,ip,comment,updated_at,updated_by,changed_attributes)
SELECT 9400,id,domain_id,host,'55.66.77.81','Клиентский VPN: Москва','2026-09-09 09:00:00','admin','domain_id,host,ip,comment'
FROM dns_names WHERE id=9004;
INSERT INTO dns_names_history (id,master_id,domain_id,host,ip,comment,updated_at,updated_by,changed_attributes)
SELECT 9401,id,domain_id,host,ip,comment,updated_at,updated_by,'ip,comment' FROM dns_names WHERE id=9004;

-- Штатный выход, оценка времени после сбоя, ручное закрытие и открытый сеанс.
UPDATE login_journal SET session_uid='00000000-0000-4000-8000-000000009001',
 end_time='2026-08-26 15:10:00',end_type=1 WHERE id=9001;
UPDATE login_journal SET session_uid='00000000-0000-4000-8000-000000009002',
 end_time='2026-08-26 08:15:00',end_type=4,flags=2 WHERE id=9002;
UPDATE login_journal SET session_uid='00000000-0000-4000-8000-000000009003',
 end_time='2026-08-27 14:30:00',end_type=101,closed_by='admin' WHERE id=9003;
UPDATE login_journal SET session_uid='00000000-0000-4000-8000-000000009004' WHERE id=9004;
COMMIT;
