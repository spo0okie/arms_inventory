<?php
namespace app\components\assets;

use yii\web\AssetBundle;
use yii\web\View;

/** Общий загрузчик Mermaid для документации, импортированных статей DokuWiki и карты сети. */
class MermaidAsset extends AssetBundle
{
	// Файлы уже доступны из web: AssetManager регистрирует загрузчик без копирования библиотеки.
	public $basePath = '@webroot';
	public $baseUrl = '@web';
	public $js = ['js/mermaid/mermaid-init.js'];
	public $jsOptions = ['position' => View::POS_HEAD];
}
