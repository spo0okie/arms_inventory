# Возможности ARMS и сценарии DEMO

Здесь собраны пользовательские сценарии для [демостенда](https://inventory.reviakin.net/).
Ссылки рассчитаны на код и [тестовый дамп](tests/_data/arms_demo.sql) одной ревизии.
Они служат маршрутом проверки после публикации. Доступность страниц зависит от прав посетителя.

В столбце «Данные» указан номер [SQL-скрипта](tests/_data/demo-seed), «база» означает
записи исходного дампа. Все примеры уже входят в дамп. Для датированных примеров
выберите указанный период. [Стандарт обновления](tests/_data/readme.md) и
[автопроверка данных](tests/_data/check-demo.php) дополняют ручную проверку интерфейса.

## ПО, маркировка и обработка уязвимостей

DEMO-CVE-001 — учебный бюллетень о вымышленных продуктах DemoLab.
Начните с карточки тега и сравните одну версию Reader на двух ОС.

| Что открыть | Что проверить | Данные |
|---|---|---|
| [Установленное ПО](https://inventory.reviakin.net/comps/view?id=9) | Сравнить ПО, закреплённое за ОС вручную, и результаты распознавания. | база |
| [Производители](https://inventory.reviakin.net/manufacturers/index), [продукт Reader](https://inventory.reviakin.net/soft/view?id=9400) | У DemoLab есть словарная запись и два продукта. Preview входит в состав Reader и встречается отдельно. | 14 |
| [Списки ПО](https://inventory.reviakin.net/soft-lists/index) | Reader относится к бесплатному ПО, Preview к игнорируемому. | 14 |
| [Reader в каталоге](https://inventory.reviakin.net/soft/index?SoftSearch%5Bdescr%5D=Reader) | В строке DemoLab Reader проверить «Обнаружено» — 3 ОС, «Паспортов» — 0. Несколько версий на одной ОС считаются один раз. | 14 |
| [Правила для версий](https://inventory.reviakin.net/soft-version-tag-rule/index) | Одно правило для двух продуктов. Нижняя граница 2.0 включена, верхняя 2.4 исключена. В истории видно добавление второго продукта. | 14 |
| [Тег DEMO-CVE-001](https://inventory.reviakin.net/tags/view?id=9400), вкладка «ПО» | Семь совпадений на трёх ОС. Если скрыть обработанные, останутся три совпадения на одной ОС. В истории тега менялось описание. | 14 |
| [ОС 9400](https://inventory.reviakin.net/comps/view?id=9400) | Reader 2.1 и Preview 2.3 не обработаны, Reader 2.2 в работе. У 2.4 тега нет. Списки с тегами раскрыты сразу. | 14 |
| [ОС 9401](https://inventory.reviakin.net/comps/view?id=9401) | Reader 2.1 митигирован, для Preview 2.2 риск принят. Тег остаётся. В истории решения по Reader видны переход из «В работе» и обоснование. | 14 |
| [ОС 9402](https://inventory.reviakin.net/comps/view?id=9402) | У отдельно установленного Preview 2.0 ложное срабатывание, для 2.1 правило неприменимо. | 14 |
| [ОС 9403](https://inventory.reviakin.net/comps/view?id=9403) | После обновления остался только Reader 2.4. ОС отсутствует в результатах правила. | 14 |
| [Обычные теги](https://inventory.reviakin.net/tags/index), [сервис](https://inventory.reviakin.net/services/view?id=4), [подразделение](https://inventory.reviakin.net/org-struct/view?id=9001) | Сравнить прямую привязку и наследование тега «Инфраструктура» от родителей. У этого тега нет статусов обработки. | 09, 14 |

## Оборудование, размещение и ОС

| Что открыть | Что проверить | Данные |
|---|---|---|
| [Категории](https://inventory.reviakin.net/tech-types/index), [модели](https://inventory.reviakin.net/tech-models/index), [оборудование](https://inventory.reviakin.net/techs/index) | От категории с цветовым маркером перейти к моделям и экземплярам, сравнить состояние, инвентарные номера, сетевые имена и ссылки управления. | база, 02, 04, 09 |
| [Рабочие места](https://inventory.reviakin.net/techs/arms), [АРМ 5](https://inventory.reviakin.net/techs/view?id=5), [ОС 5](https://inventory.reviakin.net/comps/view?id=5) | Рабочее место объединяет оборудование и ОС. Проверить состав и назначение сотруднику. | база |
| [Карта рабочих мест](https://inventory.reviakin.net/places/armmap), [по подразделениям](https://inventory.reviakin.net/places/depmap) | Сравнить размещение по помещениям и подразделениям. Второй режим зависит от настройки departments.enable. | база, 09 |
| [Стойка](https://inventory.reviakin.net/techs/view?id=18) | Проверить занятые юниты с обеих сторон, включая коммутатор 12 сзади. | 02, 09 |
| [Порты](https://inventory.reviakin.net/techs/view?id=12), [карта сети](https://inventory.reviakin.net/network-map/index?place=1) | Найти агрегат Po1 и проследить физические соединения, в том числе через телефон до ПК. | 02 |
| [Первый](https://inventory.reviakin.net/techs/view?id=23) и [второй](https://inventory.reviakin.net/techs/view?id=9001) участники стека | У устройств общий адрес 10.50.1.2 и собственные имена портов. | 02 |
| [ОС](https://inventory.reviakin.net/comps/index), [песочницы](https://inventory.reviakin.net/sandboxes/index) | Сравнить msk-1c-app в разных окружениях. Включить архивные записи и найти msk-fsrv-old. | 03, 06 |
| [Поиск дублей](https://inventory.reviakin.net/comps/dupes?sort=name) | Две записи demo-duplicate в одной песочнице. Одноимённые ОС в разных окружениях сюда не попадают. | 06, 16 |
| [Облачная платформа](https://inventory.reviakin.net/services/view?id=9002), [облачная ОС](https://inventory.reviakin.net/comps/view?id=9005) | Проверить ресурсы ВМ и связь ОС с предоставляющей её услугой. | 06 |
| [Журнал входов](https://inventory.reviakin.net/login-journal/index) | За 26–27 августа 2026 года сравнить локальный и удалённый вход, открытый сеанс, выход, расчётное время завершения и ручное закрытие. | 09, 15 |

## Люди, сервисы и обслуживание

| Что открыть | Что проверить | Данные |
|---|---|---|
| [Оргструктура](https://inventory.reviakin.net/org-struct/index), [сотрудник](https://inventory.reviakin.net/users/view?id=3), [отсутствия](https://inventory.reviakin.net/absences/index) | Иерархия, руководители, кадровые данные, история сотрудника, типы и источники отсутствий. | 05 |
| [Дерево сервисов](https://inventory.reviakin.net/services/index-tree), [сервис 17](https://inventory.reviakin.net/services/view?id=17) | Сравнить подчинённость и зависимости от сервисов 6 и 14, посмотреть персонал и типовой доступ. | база, 01 |
| [Ответственные](https://inventory.reviakin.net/services/index-by-users), [без двух сотрудников](https://inventory.reviakin.net/services/index-by-users?disabled_ids%5B1%5D=6&disabled_ids%5B2%5D=9) | Сравнить обеспеченность сервисов поддержкой при отсутствии сотрудников 6 и 9. | база, 05 |
| [Регламент](https://inventory.reviakin.net/maintenance-reqs/view?id=1), [составной регламент](https://inventory.reviakin.net/maintenance-reqs/view?id=2) | Первый входит во второй. Проверить связь требований с сервисом, ОС и оборудованием. | база, 08 |
| [Журнал работ](https://inventory.reviakin.net/maintenance-jobs/index), [работа 2](https://inventory.reviakin.net/maintenance-jobs/view?id=2) | Посмотреть работы по регламенту и работу, связанную сразу с несколькими сервисами. | база, 08 |

## Сети, DNS и доступ

| Что открыть | Что проверить | Данные |
|---|---|---|
| [L2-домены](https://inventory.reviakin.net/net-domains/index), [VLAN](https://inventory.reviakin.net/net-vlans/index), [сеть](https://inventory.reviakin.net/networks/view?id=12), [IP](https://inventory.reviakin.net/net-ips/index) | Проследить связи сети с VLAN, сегментом, адресами и их владельцами. | база, 04, 13 |
| [Архивная сеть](https://inventory.reviakin.net/networks/index?NetworksSearch%5Bname%5D=MSK_OLD_LAN) | Поиск автоматически включает архив и показывает одну сеть. При явном отключении архива результат пуст, при повторном включении сеть возвращается. | 03 |
| [Карта адресного пространства](https://inventory.reviakin.net/networks/ipam?baseIp=10.20.0.0&maxPrefix=16&minPrefix=24) | Найти занятую сеть 10.20.75.0/24 и сравнить со свободными диапазонами. | база, 13 |
| [Зона DNS](https://inventory.reviakin.net/domains/view?id=9000), [VPN](https://inventory.reviakin.net/dns-names/view?id=9004), [припаркованное имя](https://inventory.reviakin.net/dns-names/view?id=9005) | Карта зоны, несколько имён узла, два адреса одного имени, история добавления адреса и имя без адресов. | 10, 15 |
| [Интернет](https://inventory.reviakin.net/org-inet/index), [телефония](https://inventory.reviakin.net/org-phones/index), [услуга](https://inventory.reviakin.net/services/view?id=2) | Сопоставить подключения, параметры канала, сети, поставщиков и договоры. | база, 09 |
| [Типы доступа](https://inventory.reviakin.net/access-types/index), [списки ACL](https://inventory.reviakin.net/acls/index), [ACL сети](https://inventory.reviakin.net/acls/view?id=9003) | Иерархия типов, порты по умолчанию, разные ресурсы и субъекты разрешений. | 01, 07 |
| [Проброс](https://inventory.reviakin.net/aces/view?id=9100) | Проследить путь от внешнего адреса шлюза к внутреннему получателю и обратные ссылки на карточках. | 11 |
| [Маршрут 1](https://inventory.reviakin.net/aces/view?id=9200), [маршрут 2](https://inventory.reviakin.net/aces/view?id=9201) | Два сервиса идут через прокси к 1С. Общий следующий участок маршрута — запись 9202. | 12 |
| [Матрица сегментов](https://inventory.reviakin.net/segments/matrix) | Сопоставить разрешения из сегментов 1 и 8 в сегмент 6. Запись с другим типом субъекта не входит в матрицу. | 13 |
| [Расписание](https://inventory.reviakin.net/schedules/view?id=4), [временный доступ](https://inventory.reviakin.net/scheduled-access/view?id=6) | Проверить исключение из расписания и разрешения по времени, включая доступ к ОС 19. | база, 07 |

## Лицензии, договоры и материалы

| Что открыть | Что проверить | Данные |
|---|---|---|
| [Типы](https://inventory.reviakin.net/lic-types/index), [группы лицензий](https://inventory.reviakin.net/lic-groups/index), [закупка](https://inventory.reviakin.net/lic-items/view?id=9002) | Сравнить закупленное количество и назначения на оборудование, ОС и сотрудников. | база, 08 |
| [Срочная лицензия](https://inventory.reviakin.net/lic-items/view?id=9001), [ключ](https://inventory.reviakin.net/lic-keys/view?id=1) | Проверить срок действия в 2026 году и назначение ключа на ОС 3. | база, 08 |
| [Контрагент](https://inventory.reviakin.net/partners/view?id=1), [договор](https://inventory.reviakin.net/contracts/view?id=9001) | Префикс контрагента, связь с предшествующим документом 5, срок, заявка на платёж и план поставки. | 01, 08, 09 |
| [Материал](https://inventory.reviakin.net/materials/view?id=9), [расход](https://inventory.reviakin.net/materials-usages/index) | Проследить поступление по договору 4 и расход на оборудование 6. | база |

## Общие функции и зависимости от окружения

| Что открыть | Что проверить | Данные или условие |
|---|---|---|
| [Оборудование](https://inventory.reviakin.net/techs/index) | Фильтры, сортировка, выбор колонок, переключение темы, автор и время изменения. | 03, настройки пользователя |
| [Документация](https://inventory.reviakin.net/docs/index), [REST API](https://inventory.reviakin.net/site/api-doc) | Найти описание раздела и схему метода чтения. Для запроса нужны права на соответствующие данные. | Конфигурация API |
| [Оповещения](https://inventory.reviakin.net/notifications/index) | Отправленное, ожидающее отправки и сообщение с ошибкой. Для реальной отправки нужен настроенный транспорт. | 01, права администратора |
| [Журнал интеграций](https://inventory.reviakin.net/integrations-log/index) | Успех, ошибка и операция в процессе. Для синхронизации, импорта инвентаризации и входа через LDAP нужны отдельные подключения. | 01, права и настройки |
| [Роли](https://inventory.reviakin.net/rbac/role) | Сравнить доступность действий под разными ролями. | Включённый RBAC и тестовые учётные записи |
| [Продукты](https://inventory.reviakin.net/soft/index) | Генерация описания ПО через OpenAI или GigaChat. | Настроенный провайдер и разрешение на запрос |
| Фото, сканы, вложения, [вики](https://inventory.reviakin.net/wiki/links) | Открыть связанный файл или страницу. | Нужны файлы на стенде или настроенная вики |

Наличие записи о внешней операции подтверждает возможность показать её результат.
Работу самой интеграции проверяют отдельно в настроенном окружении.
Секреты, реальные персональные данные и ключи лицензий в примеры не включают.
