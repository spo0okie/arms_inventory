<?php

use kartik\datecontrol\Module;
use yii\helpers\ArrayHelper;
use yii\web\ForbiddenHttpException;
use yii\web\View;

$params = ArrayHelper::merge(
	require __DIR__ . '/params.php',
	require __DIR__ . '/params-local.php'
);
$db = ArrayHelper::merge(
	require __DIR__ . '/db.php',
	require __DIR__ . '/db-local.php'
);
$ldap = require __DIR__ . '/ldap.php';

$config = [
    'id' => 'arms',
    'name' => 'Инвентаризация',
	'language' => 'ru-RU',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log', 'slowRequestLogger', \app\components\softHub\IdentityBootstrap::class],
	'timeZone' => 'Asia/Yekaterinburg', // : Yii::$app->user->identity->timeZone ,//->php_name,
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
    ],
    'components' => [
		'assetManager' => [
			//кэш-бастер: ?v=<mtime> у ассетов — иначе после деплоя браузеры
			//держат старые CSS/JS (проявилось на пересборке custom.css)
			'appendTimestamp' => true,
			'bundles' => [
				'yii\web\JqueryAsset' => [
					'jsOptions' => [ 'position' => View::POS_HEAD ],
				],
				'kartik\select2\Select2Asset' => [
					'jsOptions' => [ 'position' => View::POS_HEAD ],
				],
				//дистовый bootstrap.css не подключаем: бутстрап-слой целиком
				//даёт наша сборка web/css/custom.css (scss/, plans/themes.md) —
				//иначе бутстрап грузится дважды (дист + тема поверх)
				'yii\bootstrap5\BootstrapAsset' => [
					'css' => [],
				],
			]
		],
        'request' => [
	        //совместимость со старой схемой публикации: адреса вида /web/api/...
	        //обслуживаются наравне с каноническими (components/Request.php)
	        'class' => 'app\components\Request',
            // !!! insert a secret key in the following (if it is empty) - this is required by cookie validation
            'cookieValidationKey' => 'pfvenO-s_B_jDeOjN-uM2tJ1eh_TVzyb',
			'parsers' => [
				'application/json' => 'yii\web\JsonParser',
			]
        ],
        'cache' => [
            'class' => 'yii\caching\FileCache',
        ],
        'user' => [
			'identityClass' => 'app\models\Users',
            'enableAutoLogin' => true,
        ],
	    'authManager' => [
		    'class' => 'yii\rbac\DbManager',
	    ],
	    'formatter' => [
	    	'locale' => 'ru-RU',
		    'dateFormat' => 'dd.MM.y',
		    'datetimeFormat' => 'dd.MM.y HH:mm:ss',
		    'currencyCode' => '',
		    'numberFormatterSymbols' => [
			    NumberFormatter::CURRENCY_SYMBOL => '',
		    ],
		    'numberFormatterOptions' => [
			    NumberFormatter::MIN_FRACTION_DIGITS => 0,
			    NumberFormatter::MAX_FRACTION_DIGITS => 2,
		    ]
	    ],
	    'errorHandler' => [
            'errorAction' => 'site/error',
        ],
        'mailer' => [
            'class' => 'yii\symfonymailer\Mailer',
	        //по умолчанию письма складываются в runtime/mail;
	        //для реальной отправки в params-local.php задать mailer.useFileTransport=false и mailer.transport
	        'useFileTransport' => $params['mailer.useFileTransport'] ?? true,
	        'transport' => $params['mailer.transport'] ?? ['scheme' => 'smtp', 'host' => 'localhost', 'port' => 25],
	        'messageConfig' => ['from' => $params['mailer.from'] ?: $params['adminEmail']],
        ],
	    //постановка оповещений в outbox (plans/notifications.md)
	    'notifier' => [
		    'class' => 'app\components\Notifier',
	    ],
	    //журнал медленных запросов -> runtime/logs/perf.log (docs/dev/perf-monitoring.md)
	    'slowRequestLogger' => [
		    'class' => 'app\components\SlowRequestLogger',
		    'threshold' => $params['perf.slow_request_seconds'] ?? 3,
	    ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
	                'except' => ['perf'], //медленные запросы идут в свой файл, в app.log не дублируются
                ],
	            [//журнал медленных запросов: отдельный файл, чтобы Zabbix следил за ним logrt-итемом
		            'class' => 'yii\log\FileTarget',
		            'logFile' => '@runtime/logs/perf.log',
		            'categories' => ['perf'],
		            'levels' => ['warning'],
		            'logVars' => [], //только сама строка, без дампа $_SERVER/$_GET
	            ],
            ],
        ],
        'db' => $db,
	    'ldap' => $ldap,
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => [
				//красивые маршруты встроенной документации: зеркалят структуру docs/help
				//(/docs/models/techs, /docs/page/models/techs/arm_id.md, /docs/img/...)
				'docs' => 'docs/index',
				'docs/models/<class:[\w-]+>' => 'docs/model',
				//совместимость: ссылка «как в файловой структуре» (…/models/<class>.md)
				//тоже открывает страницу модели — офлайн-ссылки ведут на настоящие .md
				'docs/models/<class:[\w-]+>.md' => 'docs/model',
				[
					'pattern' => 'docs/page/<path:.+>',
					'route' => 'docs/page',
					'encodeParams' => false, //path содержит слэши
				],
				[
					'pattern' => 'docs/img/<path:.+>',
					'route' => 'docs/img',
					'encodeParams' => false,
				],
                // перечисляем контроллеры которые затолкали внутрь модуля Schedules
				'<controller:(schedules|schedules-entries|scheduled-access)>' => 'schedules/<controller>/index',
				'<controller:(schedules|schedules-entries|scheduled-access)>/<action:[\w-]+>' => 'schedules/<controller>/<action>',
				'<controller:(schedules|schedules-entries|scheduled-access)>/<action:[\w-]+>/<id:\d+>' => 'schedules/<controller>/<action>',
                [//надо написать тесты для REST запросов и попробовать убрать эти правила, оставить только общие
                    'class' => 'yii\rest\UrlRule',
                    'controller' => [
						'comps'=>'api/comps',
						'contracts'=>'api/contracts',
						'domains'=>'api/domains',
						'lic-groups'=>'api/lic-groups',
						'lic-types'=>'api/lic-types',
						'login-journal'=>'api/login-journal',
						'manufacturers'=>'api/manufacturers',
						'manufacturers-dict'=>'api/manufacturers-dict',
						'net-ips'=>'api/net-ips',
						'org-struct'=>'api/org-struct',
						'partners'=>'api/partners',
						'phones'=>'api/phones',
						'scans'=>'api/scans',
						'services'=>'api/services',
						'soft'=>'api/soft',
						'soft-lists'=>'api/soft-lists',
						'techs'=>'api/techs',
						'tech-models'=>'api/tech-models',
						'tech-types'=>'api/tech-types',
						'users'=>'api/users',
                    ],
                    'pluralize' => false,
                    'prefix' => 'api'
                ],
                'api/domains/<id:[\.\w-]+>' => 'api/domains/view',
                'api/comps/<domain:[\w-]+>/<name:[\w-]+>' => 'api/comps/search',
				'GET,HEAD api/<controller:[\w-]+>/search' => 'api/<controller>/search',
				'GET,HEAD api/<controller:[\w-]+>/<id:\d+>' => 'api/<controller>/view',
				'PUT,PATCH api/<controller:[\w-]+>/<id:\d+>' => 'api/<controller>/update',
				'DELETE api/<controller:[\w-]+>/<id:\d+>' => 'api/<controller>/delete',
				'POST api/<controller:[\w-]+>' => 'api/<controller>/create',
				'GET,HEAD api/<controller:[\w-]+>' => 'api/<controller>/index',
				'OPTIONS api/<controller:[\w-]+>/<action:[\w-]+>' => 'api/<controller>/preflight'
            ],
        ],
	    'i18n' => [
		    'translations' => [
			    'kvgrid' => [
				    'class' => 'yii\i18n\PhpMessageSource',
				    'basePath' => '@vendor/kartik-v/yii2-grid/messages',
			    ],
		    ],
	    ],
    ],
    'modules' => [
        'api'       => ['class' => 'app\modules\api\Rest'],
  'schedules' => ['class' => 'app\modules\schedules\Module'],
  'gridview'  => ['class' => 'kartik\grid\Module'],
  'dynagrid'	=> [
			'class' => '\kartik\dynagrid\Module',
			'minPageSize' => 20,
			'maxPageSize' => 1000,
			'defaultPageSize' => 100,
			'dbSettings' => ['tableName'=>'ui_dynagrid'],
			'dbSettingsDtl' => ['tableName'=>'ui_dynagrid_dtl'],
		],
	    'rbac'      => [
		    'class' => 'spo0okie\rbacplus\Module',
		    'userModelLoginField'=>'Login',
			'beforeCreateController'=>function($route){
				/** @var string $route The route consisting of module, controller and action IDs. */
				/** @var Users $user */
				if (!is_object($user= Yii::$app->user->identity) || !$user->isAdmin())
					throw new ForbiddenHttpException('Access denied');
				return $route;
			}
	    ],
		'markdown' => [
			'class' => 'kartik\markdown\Module',
			'i18n' => [
				'class' => 'yii\i18n\PhpMessageSource',
				'basePath' => '@vendor/kartik-v/yii2-markdown/messages',
				'forceTranslation' => true
			],
		],
		'datecontrol' =>  [
			'class' => 'kartik\datecontrol\Module',
			'displaySettings' => [
				Module::FORMAT_DATE => 'php:Y-m-d',
				Module::FORMAT_TIME => 'php:H:i:s',
				Module::FORMAT_DATETIME => 'php:Y-m-d H:i:s',
			],
			'saveSettings' => [
				Module::FORMAT_DATE => 'php:Y-m-d',
				Module::FORMAT_TIME => 'php:H:i:s',
				Module::FORMAT_DATETIME => 'php:Y-m-d H:i:s',
			],
			'autoWidget' => true,
			'autoWidgetSettings' => [
				Module::FORMAT_DATE => ['type'=>2, 'pluginOptions'=>['autoclose'=>true]], // example
				Module::FORMAT_DATETIME => [], // setup if needed
				Module::FORMAT_TIME => [], // setup if needed
			],
		],
    ],
    'params' => $params,
];

Yii::$container->set('yii\data\Pagination', ['pageSizeLimit' => [0, 10000]]);

if (YII_ENV==='dev') {
    // configuration adjustments for 'dev' environment
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => 'yii\debug\Module',
        // uncomment the following to add your IP if you are not connecting from localhost.
        //'allowedIPs' => ['127.0.0.1', '::1'],
    ];

    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => 'yii\gii\Module',
        // uncomment the following to add your IP if you are not connecting from localhost.
        //'allowedIPs' => ['127.0.0.1', '::1'],
	    'generators'=> [
		    'crud' => [
			    'class' => 'yii\gii\generators\crud\Generator', // generator class
			    'templates' => [ //setting for out templates
				    'arms' => '@app/templates/crud/arms', // template name => path to template
			    ]
		    ],
	    	'model' => [
				'class' => 'yii\gii\generators\model\Generator', // generator class
				'templates' => [ //setting for out templates
					'arms' => '@app/templates/model/arms', // template name => path to template
				]
			]
	    ]
    ];
}
Yii::$classMap['yii\helpers\Url'] = dirname(__DIR__) . '/helpers/Url.php';
return ArrayHelper::merge(
	$config,
	require __DIR__ . '/web-local.php'
);
