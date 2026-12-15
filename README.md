# БД для инвентаризации ИТ инфрастуктуры

## FEATURES/ВОЗМОЖНОСТИ

[Подробный список возможностей и сценарии DEMO](FEATURES.md)

- [Оборудование](https://inventory.reviakin.net/techs/index) и [модели](https://inventory.reviakin.net/tech-models/index), [компоновка стоек](https://inventory.reviakin.net/techs/view?id=18), [порты и соединения](https://inventory.reviakin.net/techs/view?id=12), [карта сети](https://inventory.reviakin.net/network-map/index?place=1).
- [Рабочие места](https://inventory.reviakin.net/places/armmap), [подразделения](https://inventory.reviakin.net/places/depmap), сотрудники, руководители и [отсутствия](https://inventory.reviakin.net/absences/index).
- [Операционные системы](https://inventory.reviakin.net/comps/index), виртуальные машины, песочницы, [журнал входов](https://inventory.reviakin.net/login-journal/index) и установленное ПО.
- [Каталог ПО](https://inventory.reviakin.net/soft/index), распознавание продуктов и компонентов, [правила маркировки версий](https://inventory.reviakin.net/soft-version-tag-rule/index), статусы обработки уязвимостей и история решений.
- [Лицензии](https://inventory.reviakin.net/lic-groups/index), сроки действия, назначения сотрудникам и ОС, [лицензионные ключи](https://inventory.reviakin.net/lic-items/view?id=1).
- [ИТ-сервисы](https://inventory.reviakin.net/services/index?showChildren=1), зависимости, [ответственные](https://inventory.reviakin.net/services/index-by-users) и [оценка доступности поддержки при отсутствии сотрудников](https://inventory.reviakin.net/services/index-by-users?disabled_ids%5B1%5D=6&disabled_ids%5B2%5D=9).
- [Сегменты](https://inventory.reviakin.net/segments/index), [сети](https://inventory.reviakin.net/networks/index), [VLAN](https://inventory.reviakin.net/net-vlans/index), [IP-адреса](https://inventory.reviakin.net/networks/view?id=12), [домены и DNS](https://inventory.reviakin.net/domains/view?id=9000).
- [Правила доступа](https://inventory.reviakin.net/acls/index), пробросы, транзитные маршруты и [матрица межсегментного доступа](https://inventory.reviakin.net/segments/matrix).
- [Расписания](https://inventory.reviakin.net/schedules/view?id=4) и [временный доступ](https://inventory.reviakin.net/scheduled-access/view?id=6), в том числе для [внешних сотрудников](https://inventory.reviakin.net/partners/view?id=2).
- [Договоры](https://inventory.reviakin.net/contracts/index), контрагенты, поставки, платежи, [материалы и их расход](https://inventory.reviakin.net/materials/index).
- [Подключения к интернету](https://inventory.reviakin.net/org-inet/index) и [телефонии](https://inventory.reviakin.net/org-phones/index), [связь услуг с договорами](https://inventory.reviakin.net/services/view?id=2).
- [Регламенты обслуживания](https://inventory.reviakin.net/maintenance-reqs/index) и [выполненные работы](https://inventory.reviakin.net/maintenance-jobs/index).
- [Теги](https://inventory.reviakin.net/tags/index) и их наследование, история изменений, [уведомления](https://inventory.reviakin.net/notifications/index), REST API, [журнал интеграций](https://inventory.reviakin.net/integrations-log/index) и генерация описаний ПО с помощью ИИ.

## REQUIREMENTS/ТРЕБОВАНИЯ

PHP 8.1
MariaDB 10

## INSTALLATION/УСТАНОВКА

[Установка](https://wiki.reviakin.net/%D0%B8%D0%BD%D0%B2%D0%B5%D0%BD%D1%82%D0%B0%D1%80%D0%B8%D0%B7%D0%B0%D1%86%D0%B8%D1%8F:%D1%83%D1%81%D1%82%D0%B0%D0%BD%D0%BE%D0%B2%D0%BA%D0%B0)

## CONFIGURATION/НАСТРОЙКА

[Настройка](https://wiki.reviakin.net/%D0%B8%D0%BD%D0%B2%D0%B5%D0%BD%D1%82%D0%B0%D1%80%D0%B8%D0%B7%D0%B0%D1%86%D0%B8%D1%8F:%D0%BD%D0%B0%D1%81%D1%82%D1%80%D0%BE%D0%B9%D0%BA%D0%B0)

## Дополнительная документация

- [Справка пользователя](docs/help/README.md)
- [Документация для разработчиков](docs/dev/README.md)
- [Структура проекта](structure.md)
- [Стандарты кодирования](standards.md)
- [Тесты](tests/readme.md)
- [Swagger/OpenAPI](swagger/readme.md)
