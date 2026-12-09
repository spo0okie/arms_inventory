<?php

namespace app\helpers;

use app\assets\AppAsset;
use app\assets\TooltipsterAsset;
use app\components\assets\ExpandableCardWidgetAsset;
use Yii;

/** Готовит CSS для карточек ARMS, показанных внутри DokuWiki. */
class WikiTooltipCss
{
    /** Собирает таблицу стилей из текущих наборов ресурсов приложения. */
    public static function render(): string
    {
        $web = Yii::getAlias('@webroot');
        $base = Yii::$app->request->hostInfo . Yii::$app->request->baseUrl;
        $tooltip = new TooltipsterAsset();
        $app = new AppAsset();
        $card = new ExpandableCardWidgetAsset();
        $css = '';

        // Tooltipster создаёт в body также измеритель и стрелки вне самой карточки.
        foreach ($tooltip->css as $path) {
            $css .= self::read("$web/$path", "$base/$path");
        }

        // Границы охватывают содержимое подсказок и вставок, в том числе клон для замера.
        $css .= "\n@scope (.tooltipster-base, .tooltipster-ruler, .inventory_plugin_item) {\n";
        // Читаем исходник виджета даже при наличии старой опубликованной копии в assets.
        $cardUrl = Yii::$app->assetManager->getPublishedUrl($card->sourcePath);
        foreach ($card->css as $path) {
            $css .= self::read($card->sourcePath . "/$path", Yii::$app->request->hostInfo . "$cardUrl/$path");
        }
        foreach ($app->css as $path) {
            // В вики иконки обрабатывает свой Font Awesome. Файл локальной палитры необязателен.
            if (!is_string($path) || !str_starts_with($path, 'css/')
                || ($path === 'css/codes.private.css' && !is_file("$web/$path"))) {
                continue;
            }
            $css .= self::read("$web/$path", "$base/$path");
        }
        return $css . "\n}\n";
    }

    /** Переносит CSS в общий ответ с сохранением адресов изображений и шрифтов ARMS. */
    private static function read(string $file, string $url): string
    {
        $css = file_get_contents($file);
        if ($css === false) {
            throw new \RuntimeException("Не удалось прочитать файл CSS $file");
        }
        // В собранном файле кодировка уже задана заголовком. Переменные :root нужны на корне карточки.
        $css = preg_replace('~^\s*@charset\s+["\'][^"\']*["\'];~i', '', $css);
        $css = preg_replace('~^[ \t]*:root\b~m', ':scope', $css);
        $css = preg_replace_callback('~url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s\)]+))\s*\)~i', static function ($match) use ($url) {
            $path = $match[1] ?? $match[2] ?? $match[3];
            // Абсолютные и встроенные ресурсы, а также ссылки на SVG-фрагменты уже самодостаточны.
            if ($path === '' || preg_match('~^(?:[a-z][a-z0-9+.-]*:|//|#)~i', $path)) {
                return $match[0];
            }
            $base = $path[0] === '/' ? Yii::$app->request->hostInfo : dirname($url) . '/';
            return 'url("' . addcslashes($base . $path, '"') . '")';
        }, $css, -1, $count, PREG_UNMATCHED_AS_NULL);
        return "\n" . $css . "\n";
    }
}
