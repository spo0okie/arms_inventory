# Структура проекта ARMS (Automated Resource Management System)

## Общее описание

**ARMS** - это система автоматизированной инвентаризации ИТ-инфраструктуры предприятия, построенная на фреймворке Yii2. Система предназначена для комплексного учета оборудования, программного обеспечения, лицензий, сетевой инфраструктуры и предоставляемых ИТ-сервисов.

### Основные возможности

[Реестр возможностей и примеры в тестовом дампе](FEATURES.md) · [Правила подготовки DEMO](tests/_data/readme.md)

- **Инвентаризация** — площадки, подразделения, сотрудники, рабочие места, модели и экземпляры оборудования, стойки, порты, стеки и карты связей.
- **ОС и ПО** — физические и виртуальные узлы, песочницы, сеансы пользователей, распознавание ПО, словарь производителей, списки и компоненты продуктов.
- **Маркировка** — прямые и наследуемые теги, правила для версий ПО, решения по каждой установке, история решений, тегов и правил.
- **Лицензии** — группы, типы, сроки, ключи, назначения и контроль использования.
- **Сети** — сегменты, L2-домены, VLAN, сети, адреса, DNS, интернет и телефония.
- **Доступ** — ACL и ACE, типы доступа, пробросы, транзит, матрица сегментов, расписания и временные разрешения.
- **Сервисы** — иерархия, зависимости, ответственные и поддержка с учётом отсутствий сотрудников.
- **Обслуживание** — составные регламенты, объекты обслуживания и журнал работ.
- **Документы и материалы** — контрагенты, договоры, правопреемство, платежи, поставки и расход материалов.
- **Общие функции** — история изменений, архив, маркеры, настройки таблиц, права доступа и уведомления.
- **Интеграции** — REST API, синхронизация, журнал операций и генерация описаний ПО через OpenAI или GigaChat.

---

## Технологический стек

### Backend

- **PHP**: 8.1+
- **Framework**: Yii2
- **База данных**: MariaDB 10

### Frontend

- **Bootstrap 5**: основной UI-фреймворк
- **Kartik-v виджеты**: расширенные компоненты для Yii2
  - DynaGrid: динамические таблицы с настройкой колонок
  - Select2: расширенные выпадающие списки
  - DateTimePicker: выбор даты и времени
  - FileInput: загрузка файлов
  - Markdown: работа с markdown-разметкой

---

## Структура директорий

```text
arms/
├── assets/              # Frontend-ресурсы (JS, CSS, изображения)
├── components/          # Переиспользуемые компоненты приложения
├── config/              # Конфигурационные файлы
├── console/             # Консольные команды (CLI)
├── controllers/         # Web-контроллеры (MVC)
├── docker/              # Docker-конфигурация
├── helpers/             # Вспомогательные классы
├── mail/                # Email-шаблоны
├── migrations/          # Миграции базы данных
├── models/              # Модели данных (ActiveRecord)
│   ├── base/            # Базовый класс ArmsModel и его трейты
│   ├── links/           # Модели связующих таблиц (M2M)
│   ├── traits/          # Трейты для моделей
│   └── ui/              # UI-модели (формы, представления)
├── modules/             # Модули приложения
│   ├── api/             # REST API модуль
│   │   └── controllers/ # REST контроллеры
│   └── schedules/       # Модуль расписаний
│       ├── controllers/ # Контроллеры расписаний
│       ├── helpers/     # Вспомогательные классы
│       ├── migrations/  # Миграции модуля
│       ├── models/      # Модели расписаний
│       │   └── traits/  # Трейты моделей расписаний
│       ├── tests/       # Тесты модуля
│       └── views/       # Представления расписаний
├── runtime/             # Временные файлы, логи, кэш
├── scss/                # SCSS исходники стилей
├── swagger/             # Swagger-документация API
├── templates/           # Шаблоны для генераторов кода
├── tests/               # Тесты (Codeception)
├── views/               # Представления (View)
├── web/                 # Публичная директория (DocumentRoot веб-сервера)
├── zabbix/              # Шаблон Zabbix для мониторинга инсталляции ARMS
├── composer.json        # Зависимости PHP
└── yii                  # Консольная точка входа
```

---

## Ключевые директории

### `/controllers` - Web-контроллеры

Контроллеры обрабатывают HTTP-запросы и управляют бизнес-логикой. Все контроллеры наследуются от [`ArmsBaseController`](controllers/ArmsBaseController.php), который предоставляет:

- CRUD-операции (Create, Read, Update, Delete)
- Контроль доступа через RBAC
- Ajax-поддержка
- Валидация данных
- Архивирование записей
- История изменений

---

### `/models` - Модели данных

Модели представляют данные и бизнес-логику. Все модели наследуются от [`ArmsModel`](models/base/ArmsModel.php), который расширяет `ActiveRecord` и добавляет:

- Автоматическое журналирование изменений
- Работу с many-to-many связями через LinkerBehavior
- Рекурсивные атрибуты (для иерархических моделей)
- Синхронизацию с удаленными системами
- Внешние ссылки (external_links)
- Валидацию и кастомные правила

**Модели соответствуют контроллерам:**

- Каждый контроллер работает со своей моделью
- Для моделей с поиском есть Search-классы (например, [`CompsSearch`](models/CompsSearch.php))
- Для моделей с историей есть History-классы (например, [`CompsHistory`](models/CompsHistory.php))

**Вспомогательные директории:**

- [`models/links/`](models/links) - модели связующих таблиц many-to-many
- [`models/traits/`](models/traits) - переиспользуемые трейты
- [`models/ui/`](models/ui) - модели UI-настроек

---

### `/components` - Компоненты приложения

#### Виджеты

Переиспользуемые UI-компоненты для отображения данных:

- [`DynaGridWidget`](components/DynaGridWidget.php) - динамическая таблица с настройкой колонок
- [`RackWidget`](components/RackWidget.php) - визуализация стойки оборудования
- [`HistoryWidget`](components/HistoryWidget.php) - виджет истории изменений
- [`WikiPageWidget`](components/WikiPageWidget.php) - отображение Wiki-страниц
- [`WikiTextWidget`](components/WikiTextWidget.php) - рендеринг Wiki-разметки

**Специализированные виджеты:**

- [`LinkObjectWidget`](components/LinkObjectWidget.php) - ссылка на объект
- [`ListObjectsWidget`](components/ListObjectsWidget.php) - список связанных объектов
- [`DeleteObjectWidget`](components/DeleteObjectWidget.php) - кнопка удаления
- [`UpdateObjectWidget`](components/UpdateObjectWidget.php) - кнопка редактирования

#### LLM-интеграция

[`components/llm/LlmClient`](components/llm/LlmClient.php) - клиент для работы с OpenAI API:

**Возможности:**

- Автоматическая генерация описаний программного обеспечения
- Генерация технических характеристик оборудования
- Поддержка proxy для доступа к API провайдера
- Абстракция провайдеров: OpenAI или GigaChat (выбирается по доступности, см. `LlmClient::__construct`)

#### Формы

[`components/Forms/`](components/Forms) - компоненты для работы с формами:

- [`ArmsForm`](components/Forms/ArmsForm.php) - базовый класс форм
- Валидация через Ajax
- Динамические поля (зависимые выпадающие списки)

#### Колонки Grid

В [components/gridColumns/](components/gridColumns) находятся
[DefaultColumn](components/gridColumns/DefaultColumn.php) для значений,
[ItemColumn](components/gridColumns/ItemColumn.php) для ссылок,
[ColumnWrap](components/gridColumns/ColumnWrap.php) для режимов ячейки
и [ExpandableCardColumn](components/gridColumns/ExpandableCardColumn.php) для прежних таблиц.
Фильтры, редакторы и вывод связанных объектов задаются в
[каталогах колонок](docs/dev/grids.md#каталог-колонок).

---

### `/helpers` - Вспомогательные классы

Утилиты для работы с данными:

- [`ArrayHelper`](helpers/ArrayHelper.php) - расширенная работа с массивами
- [`StringHelper`](helpers/StringHelper.php) - работа со строками
- [`DateTimeHelper`](helpers/DateTimeHelper.php) - работа с датами
- [`RestHelper`](helpers/RestHelper.php) - помощник для REST API запросов
- [`WikiHelper`](helpers/WikiHelper.php) - парсинг Wiki-разметки
- [`WikiLinksScanner`](helpers/WikiLinksScanner.php) - обратные ссылки в wiki:
  ищет по всей инвентаризации, на какие страницы wiki она ссылается
  (вики-ссылки и включения `{{page>...}}` в полях с рендером через DokuWiki,
  адреса страниц в полях-списках ссылок, плюс тексты включенных страниц);
  интервики-ссылки в другие wiki собираются отдельно. Отчет отдает
  [`WikiController::actionLinks()`](controllers/WikiController.php),
  описание - в [docs/help/admin/integrations/dokuwiki.md](docs/help/admin/integrations/dokuwiki.md)
- [`QueryHelper`](helpers/QueryHelper.php) - построение SQL-запросов
- [`FieldsHelper`](helpers/FieldsHelper.php) - работа с полями моделей
- [`MacsHelper`](helpers/MacsHelper.php) - работа с MAC-адресами
- [`HtmlHelper`](helpers/HtmlHelper.php) - генерация HTML
- [`DocsHelper`](helpers/DocsHelper.php) - встроенная документация: поиск/рендер
  MD-страниц из [`docs/help/`](docs/help/README.md) с учётом каталога
  переопределений заказчика (`params['docsOverridePath']`); страницы отдаёт
  [`DocsController`](controllers/DocsController.php), конвенция ведения
  документации — в [docs/help/README.md](docs/help/README.md)

---

### `/console/commands` - Консольные команды

CLI-команды для административных задач:

- [`CompsController`](console/commands/CompsController.php) - работа с компьютерами
- [`SoftController`](console/commands/SoftController.php) - работа с ПО
- [`TechModelsController`](console/commands/TechModelsController.php) - работа с моделями оборудования
- [`SyncController`](console/commands/SyncController.php) - синхронизация с удаленными системами
- [`IpController`](console/commands/IpController.php) - работа с IP-адресами
- [`LoginJournalController`](console/commands/LoginJournalController.php) - анализ журнала входов
- [`UsersController`](console/commands/UsersController.php) - управление пользователями
- [`RbacController`](console/commands/RbacController.php) - управление правами доступа
- [`OrgStructController`](console/commands/OrgStructController.php) - работа с оргструктурой
- [`SchedulesController`](console/commands/SchedulesController.php) - обслуживание расписаний (индивидуальные/безымянные)

**Использование:**

```bash
php yii comps/rescan              # Пересканировать компьютеры
php yii sync/pull-soft            # Синхронизировать ПО
php yii rbac/init                 # Инициализация RBAC
```

---

### `/modules` - Модули приложения

#### REST API модуль

[`modules/api/Rest`](modules/api/Rest.php) - RESTful API для программного доступа:

**Особенности:**

- Автоматическое создание контроллеров для моделей
- Поддержка стандартных REST-операций (GET, POST, PUT, DELETE)
- Фильтрация и поиск
- Пагинация
- Swagger-документация

**Endpoints:**

```text
GET    /api/comps              # Список компьютеров
GET    /api/comps/123          # Компьютер по ID
POST   /api/comps              # Создать компьютер
PUT    /api/comps/123          # Обновить компьютер
DELETE /api/comps/123          # Удалить компьютер
GET    /api/comps/search       # Поиск
```

**Доступные ресурсы API:**

- comps, contracts, domains
- lic-groups, lic-types, login-journal
- manufacturers, net-ips, org-struct
- partners, phones, scans, services
- soft, soft-lists, techs, tech-models, tech-types
- users

---

### `/views` - Представления (Views)

В каталоге модели могут находиться следующие представления.

```text
views/{model-name}/
├── index.php        # Локальная страница списка, если нужна
├── view.php         # Просмотр одного объекта
├── create.php       # Создание нового
├── update.php       # Редактирование
├── _form.php        # Форма (переиспользуется в create/update)
├── item.php         # Краткое представление (для списков)
├── ttip.php         # Всплывающая подсказка
├── card.php         # Необязательная общая карточка для view и ttip
└── columns.php      # Каталог колонок, в том числе для общего index
```

**Общие layouts:**

- [`views/layouts/main.php`](views/layouts/main.php) - основной layout
- [`views/layouts/menu.php`](views/layouts/menu.php) - главное меню
- [`views/layouts/index.php`](views/layouts/index.php) - общий layout для списков моделей, для которых нет индивидуального
- [`views/layouts/view.php`](views/layouts/view.php) - общий layout для просмотра моделей, для которых нет индивидуального

---

### `/tests` - Тесты

Подробное описание в [`tests/readme.md`](tests/readme.md)

---

## Ключевые архитектурные решения

### Публикация и адреса

Корень сайта (DocumentRoot) - подпапка [`web/`](web), а не корень проекта: код, конфиги
и `runtime` остаются вне зоны досягаемости веб-сервера, а адреса приложения не содержат
лишних токенов (`/techs/index`, `/api/users`).

Первый релиз публиковался иначе - DocumentRoot указывал на корень проекта, а
[`.htaccess`](.htaccess) переписывал запросы в `web/`, из-за чего во всех адресах оседал
токен `/web`. Такие адреса до сих пор в ходу у внешних интеграций, поэтому поддержаны
явно: [`web/.htaccess`](web/.htaccess) срезает префикс на уровне веб-сервера (чтобы по
старому адресу отдавалась и статика), а [`app\components\Request`](components/Request.php) -
из пути запроса. Совместимость прозрачная, без редиректа, и выключается настройкой
`request.legacyPathPrefix=null`. Подробности - [docs/help/admin/install.md](docs/help/admin/install.md).

### Базовый контроллер

[`ArmsBaseController`](controllers/ArmsBaseController.php)

Все контроллеры наследуются от базового, который предоставляет:

- CRUD операции (index,view,delete,update,create)
- async-grid - аналогично index, но без layout для отдачи в другие формы (через ajax)
- RBAC контроль доступа, выбрасывает исключения 403 и 401 в случае отсутствия доступа (см. buildAccessRules)

**Карта доступа:**

```php
public function accessMap() {
    return [
        self::PERM_VIEW => ['index', 'view', 'search'],
        self::PERM_EDIT => ['create', 'update', 'delete'],
    ];
}
```

### Базовая модель

Все модели наследуются от базовой: [`ArmsModel`](models/base/ArmsModel.php)
Оч подробно документирована; также документированы все использованные в ней трейты.

### История изменений (History Journal)

Для каждой важной модели создается History-модель:

```php
class CompsHistory extends HistoryModel
{
    public $masterClass = Comps::class;
}
```

**Просмотр истории:**

```php
$history = CompsHistory::find()
    ->where(['master_id' => $id])
    ->orderBy(['updated_at' => SORT_DESC])
    ->all();
```

### 4. Many-to-Many связи

Через voskobovich/yii2-linker-behavior:

```php
class Service extends ArmsModel
{
    public function behaviors() {
        return [
            'linksBehavior' => [
                'class' => LinkerBehavior::class,
                'relations' => [
                    'user_ids' => 'users',  // М2М с пользователями
                ],
            ],
        ];
    }
    
    public function getUsers() {
        return $this->hasMany(Users::class, ['id' => 'user_id'])
            ->viaTable('{{%users_in_services}}', ['service_id' => 'id']);
    }
}
```

**Использование:**

```php
$service->user_ids = [1, 2, 3];  // Привязка
$service->save();
```

### 5. RBAC (Role-Based Access Control)

Управление доступом через [`spo0okie/yii2-rbac-plus`](https://github.com/spo0okie/yii2-rbac-plus):

**Проверка прав:**

```php
if (Yii::$app->user->can('edit-comps')) {
    // Разрешено редактирование компьютеров
}
```

**Управление через интерфейс:**

- `/rbac/` - управление ролями и разрешениями
- `/rbac/assignments` - назначение ролей пользователям

### 6. DynaGrid - динамические таблицы

[Общий шаблон](views/layouts/index.php) подключает [DynaGridWidget](components/DynaGridWidget.php).
Персональная раскладка содержит набор, порядок колонок, сортировку и фильтры.
[UiTablesCols](models/ui/UiTablesCols.php) хранит ширину и режим отображения.
См. [стандарт таблиц](docs/dev/grids.md) и [пользовательскую справку](docs/help/guides/tables.md).

---

## Конфигурация

### Основные файлы конфигурации

#### [`config/web.php`](config/web.php) - Web-приложение

```php
'components' => [
    'db' => [...],              // Подключение к БД
    'ldap' => [...],            // LDAP/AD аутентификация
    'user' => [
        'identityClass' => 'app\models\Users',
        'enableAutoLogin' => true,
    ],
    'authManager' => [
        'class' => 'yii\rbac\DbManager',  // RBAC в БД
    ],
],
'modules' => [
    'api' => [...],             // REST API
    'rbac' => [...],            // Управление доступом
    'gridview' => [...],        // Kartik Grid
    'dynagrid' => [...],        // Динамические таблицы
],
```

#### [`config/console.php`](config/console.php) - Консольное приложение

```php
'controllerNamespace' => 'app\console\commands',
'controllerMap' => [
    'migrate' => [
        'class' => 'yii\console\controllers\MigrateController',
        'migrationNamespaces' => ['app\migrations'],
    ],
],
```

#### Локальные конфигурации (не в git)

Используются для возможности совмещения персональных настроек инстанса с default настройками, хранящимися в git.

- `config/db-local.php` - подключение к БД
- `config/web-local.php` - локальные настройки web
- `config/params-local.php` - параметры приложения

---

## Интеграции

### 0. Механизм интеграций с внешними ИС

Подключаемые провайдеры интеграций (Zabbix, телефония, SMS, AD, ...):
живые панели данных и действия во внешних системах из карточек объектов.
Архитектура и контракт для разработчиков — [docs/dev/integrations.md](docs/dev/integrations.md);
включение на инстансе — [docs/help/admin/integrations/providers.md](docs/help/admin/integrations/providers.md).

- [`components/integrations/IntegrationProvider.php`](components/integrations/IntegrationProvider.php) — контракт провайдера
- [`components/integrations/IntegrationsRegistry.php`](components/integrations/IntegrationsRegistry.php) — реестр (строится из `params['integrations']`)
- [`controllers/IntegrationsController.php`](controllers/IntegrationsController.php) — proxy-контроллер панелей и действий
- [`components/integrations/PanelsWidget.php`](components/integrations/PanelsWidget.php) — блок интеграций в карточке объекта
- [`components/integrations/AttributeActionsWidget.php`](components/integrations/AttributeActionsWidget.php) — действия у атрибута (иконка SMS у телефона)
- [`models/IntegrationsLog.php`](models/IntegrationsLog.php) — журнал выполненных действий
- Провайдеры: [`components/integrations/providers/`](components/integrations/providers):
  - `SmsProvider` — отправка SMS (иконки у телефонов + standalone-форма);
  - `HttpTemplateProvider` — декларативный: интеграция «одна панель по
    одному GET» описывается целиком конфигом (первый клиент — панель
    телефонии ast22-phones, шаблон `providers/views/pbx/status.php`);
  - `AdUserProvider` — учётка ActiveDirectory сотрудника (поверх
    ldap-компонента): панель-справка + именные действия (L2+: личные
    креды исполнителя) — сброс пароля, создание учётки (формы
    `AdCreateAccountForm`: логин транслитом «фамилия.и», дерево OU,
    группы) и восстановление после увольнения (`AdRestoreAccountForm`:
    включение + пароль + переезд по зеркалу пути увольнения). Пароли
    доставляются через SMS-провайдера и не показываются исполнителю;
    кнопки — внутри панели, по живому состоянию учётки в AD;
  - `AdComputerProvider` — панель-справка ActiveDirectory об ОС: путь
    учётки компьютера в дереве (DN) и его группы;

Включение — на инстансе в `params-local.php`:

```php
'integrations' => [
    'sms' => [
        'class' => \app\components\integrations\providers\SmsProvider::class,
        'url' => 'https://sms-gw.local/send?phone={phone}&text={text}',
    ],
],
```

RBAC-права (`view-integration-<id>`, `edit-integration-<id>-<action>`)
создаются командой `yii rbac/init` по реестру включённых провайдеров.
Доступ следует модели авторизации ядра (`useRBAC`/`authorizedView`):
панель = просмотр, действие = изменение.

### 1. LDAP/Active Directory

Доступ к AD инкапсулирован в компоненте
[`app\components\ldap\LdapService`](components/ldap/LdapService.php)
(поверх [`directorytree/ldaprecord`](https://ldaprecord.com); миграция с
заброшенного adldap2 — 2026-08). Это **единственная** точка приложения,
знающая о LDAP-библиотеке: аутентификация ([`Users::validatePassword`](models/Users.php))
и интеграции AD ([`AdUserProvider`](components/integrations/providers/AdUserProvider.php),
[`AdComputerProvider`](components/integrations/providers/AdComputerProvider.php))
ходят в AD только через `Yii::$app->ldap`.

Настройка — `config/ldap.php` (файл в `.gitignore`, секреты не в репозитории;
пример структуры — ниже):

```php
'ldap' => [
    'class' => \app\components\ldap\LdapService::class,
    'connection' => [
        'hosts' => ['dc.example.com'],
        'port' => 636,
        'base_dn' => 'DC=example,DC=com',
        'account_suffix' => '@example.com',
        'username' => 'svc_ldap@example.com',
        'password' => 'secret',
        'use_ssl' => true,   //порт 636 = LDAPS
    ],
],
```

Диагностика против живого DC: `yii ldap/ping`, `yii ldap/account <login>`,
`yii ldap/auth <login> <password>`
([`LdapController`](console/commands/LdapController.php)).
Соединение ленивое: недоступность DC не роняет обращение к компоненту
500-й — `validatePassword` ловит сбой и показывает «служба недоступна».

### 2. OpenAI API

Генерация описаний через LLM:

```php
$llm = new LlmClient();

// Описание ПО
$description = $llm->generateSoftwareDescription('Adobe Photoshop');
// Возвращает: {short, license, cost, description, links}

// Описание модели оборудования
$description = $llm->generateTechModelDescription(
    'Laptop',
    'Dell Latitude 5520',
    $template
);
```

### 3. Swagger/OpenAPI

Документация API генерируется автоматически через аннотации:

```php
/**
 * @OA\Get(
 *     path="/api/comps",
 *     summary="Список компьютеров",
 *     @OA\Response(response=200, description="OK")
 * )
 */
public function actionIndex() { ... }
```

**Доступ к документации:** Swagger UI — `/site/api-doc`, OpenAPI JSON — `/site/api-json`

### 4. Wiki (dokuwiki)

- Рендер ссылок на Wiki-страницы в описаниях объектов
- Возможность использования dokuwiki как внешний renderer для описаний объектов. Такое описание будет аснинхронно отправлено в интегрированную вики, отрендерено там и подгружено обратно в ARMS для отображения.

---

## Docker

В директории [`docker/`](docker) находятся файлы для контейнеризации:

```bash
docker-compose up -d
```

**Сервисы:**

- Web-сервер (Apache/Nginx)
- PHP-FPM
- MariaDB
- PHPMyAdmin (опционально)

---

## Документация

- [Структура проекта](structure.md)
- [Документация для разработчиков](docs/dev/README.md)
- [Стандарты кодирования](standards.md)
- [Тесты](tests/readme.md)
- [Swagger/OpenAPI](swagger/readme.md)

### Встроенная документация REST API (Swagger UI) доступна по адресу: `/site/api-doc`

### Внешние ссылки

- [Wiki проекта](https://wiki.reviakin.net/инвентаризация)
- [Demo](https://inventory.reviakin.net/)

---

## Поддержка и разработка

### Структура кода

**Стандарты:**

- PSR-4 autoloading
- PSR-2 code style (частично)
- Документация методов через PHPDoc

**Best practices:**

- DRY (Don't Repeat Yourself)
- SOLID принципы
- MVC паттерн
