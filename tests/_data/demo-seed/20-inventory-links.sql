-- Сервис VPN зависит от обоих сервисов. Показываем подпись из карточки и заданную вручную.
SET NAMES utf8mb4;
UPDATE services SET notebook='Для доступа нужны {{inventory:service:6}} и {{inventory:service:14|внутренний DNS}}.'
WHERE id=17;

-- В Markdown ссылка работает рядом с выделением, а пример в коде остаётся текстом.
UPDATE networks SET notepad='**Маршрутизация** — {{inventory:service:6|сервис сети}}. Пример записи — `{{inventory:service:6}}`.'
WHERE id=12;
