-- Обычный тег без статусов. Пять альтернативных правил для одного учебного продукта.
-- Числовой формат и несколько продуктов в одном правиле показаны на этапе 14.
SET NAMES utf8mb4;
SET time_zone = '+00:00';
START TRANSACTION;
SET @stamp='2026-12-10 09:00:00';
DELETE FROM soft_version_tag_rules_history WHERE master_id BETWEEN 9700 AND 9704;
DELETE FROM soft_version_tag_rule_products WHERE rule_id BETWEEN 9700 AND 9704;
DELETE FROM soft_version_tag_rules WHERE id BETWEEN 9700 AND 9704;
DELETE FROM tags_history WHERE master_id=9700;
DELETE FROM tags_links WHERE tag_id=9700;
DELETE FROM tags WHERE id=9700;
DELETE FROM soft_hits WHERE comp_id BETWEEN 9700 AND 9705;
DELETE FROM comps WHERE id BETWEEN 9700 AND 9705;
DELETE FROM soft WHERE id=9700;

INSERT INTO soft (id,manufacturers_id,descr,items,comment,archived,updated_at,updated_by)
VALUES (9700,9400,'Converter','DemoLab Converter','Учебные пакеты в разных дистрибутивах',0,@stamp,'admin');
INSERT INTO tags (id,name,slug,color,description,usage_count,inheritable,created_at,updated_at,updated_by)
VALUES (9700,'DemoLab: ветки пакетов','demo-package-branches','#325e86','Учитываются версия пакета и условия на ОС. Контрольная ОС 9705 не подходит.',5,0,@stamp,@stamp,'admin');
INSERT INTO tags_history (id,master_id,name,slug,color,description,archived,inheritable,updated_at,updated_by,changed_attributes)
SELECT id,id,name,slug,color,description,0,0,updated_at,updated_by,'name,slug,color,description' FROM tags WHERE id=9700;
INSERT INTO soft_version_tag_rules (id,tag_id,format,conditions,updated_at,updated_by) VALUES
(9700,9700,'semver','{"full":{"op":"range","lowerOp":">=","value":"1.0.0-rc.1","upperOp":"<","end":"1.0.0"}}',@stamp,'admin'),
(9701,9700,'deb-full','{"full":{"op":"=","value":"2:2.1-3"}}',@stamp,'admin'),
(9702,9700,'rpm','{"full":{"op":"=","value":"1:3.0-3.el9"}}',@stamp,'admin'),
(9703,9700,'debian','{"@os":{"op":"=","value":"Debian"},"@major":{"op":"=","value":"12"},"release":{"op":"=","value":"12"},"update":{"op":"<","value":"3"}}',@stamp,'admin'),
(9704,9700,'ubuntu','{"@os":{"op":"=","value":"Ubuntu"},"base":{"op":"=","value":"1:1.24.0-2"},"revision":{"op":"<","value":"7.21"}}',@stamp,'admin');
INSERT INTO soft_version_tag_rule_products (rule_id,soft_id)
SELECT id,9700 FROM soft_version_tag_rules WHERE tag_id=9700;
INSERT INTO soft_version_tag_rules_history (id,master_id,tag_id,format,conditions,soft_ids,updated_at,updated_by,changed_attributes)
SELECT id,id,tag_id,format,conditions,'9700',updated_at,updated_by,'tag_id,format,conditions,soft_ids'
FROM soft_version_tag_rules WHERE tag_id=9700;

-- У ОС 9703 и 9705 одинаковый пакет. Различается только выпуск ОС.
INSERT INTO comps (id,domain_id,name,os,raw_soft,updated_at,updated_by)
SELECT id,1,CONCAT('DEMO-PKG-',id),os,JSON_OBJECT('publisher','DemoLab','name','DemoLab Converter','version',ver),@stamp,'admin'
FROM (
 SELECT 9700 id,'Windows 11' os,'1.0.0-rc.2' ver
 UNION ALL SELECT 9701,'Debian 11','2:2.1-3'
 UNION ALL SELECT 9702,'Rocky Linux 9','1:3.0-3.el9'
 UNION ALL SELECT 9703,'Debian GNU/Linux 12','1:2.4.7-3+deb12u2+b1'
 UNION ALL SELECT 9704,'Ubuntu 24.04','1:1.24.0-2ubuntu7.20'
 UNION ALL SELECT 9705,'Debian GNU/Linux 13','1:2.4.7-3+deb12u2+b1'
) packages;
INSERT INTO soft_hits (id,comp_id,soft_id,hits,version)
SELECT id+15,id,9700,JSON_ARRAY(JSON_OBJECT('string','DemoLab Converter','mask','DemoLab Converter')),
 JSON_UNQUOTE(JSON_EXTRACT(raw_soft,'$.version')) FROM comps WHERE id BETWEEN 9700 AND 9705;
INSERT INTO tags_links (id,tag_id,model_class,model_id,created_at)
SELECT id-306,9700,'app\\models\\SoftHits',id,@stamp FROM soft_hits WHERE comp_id BETWEEN 9700 AND 9704;
COMMIT;
