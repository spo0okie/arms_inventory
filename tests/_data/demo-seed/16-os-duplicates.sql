-- В отличие от клонов из 06, эти две ОС находятся в одной песочнице.
SET NAMES utf8mb4;
SET time_zone = '+00:00';
DELETE FROM comps WHERE id IN (9500,9501);
INSERT INTO comps (id,domain_id,name,os,sandbox_id,comment,updated_at,updated_by) VALUES
(9500,1,'demo-duplicate','Windows 10',1,'Учебный дубль до переустановки','2026-09-10 10:00:00','admin'),
(9501,1,'demo-duplicate','Windows 11',1,'Учебный дубль после переустановки','2026-09-11 10:00:00','admin');
