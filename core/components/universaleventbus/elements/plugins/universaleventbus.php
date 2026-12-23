<?php
/**
 * @author Arthur Shevchenko (shev.art.v@yandex.ru)
 * @description Плагин для подключения UniversalEventBus.
 * @var \modX $modx
 * @var array $scriptProperties
 */

use UniversalEventBus\EventBus;

$basePath = $modx->getOption('base_path', null, $_SERVER['DOCUMENT_ROOT'] . '/');
$autoload = $basePath . 'core/components/universaleventbus/services/vendor/autoload.php';
// При удалении пакета файлы исчезают раньше плагина: без них сайт должен открываться.
if (!is_file($autoload)) {
    return;
}
require_once $autoload;
$EventBus = new EventBus($modx, $scriptProperties);

switch ($modx->event->name) {
    case 'OnLoadWebDocument':
        $EventBus->setContextCookie();
        $EventBus->loadJS($modx->resource->template);
        break;
    case 'OnCacheUpdate':
        $EventBus->cleanCache();
        break;
    case 'msOnCreateOrder':
        $EventBus->rememberOrder((int) $scriptProperties['msOrder']->get('id'));
        break;
    case 'OnBeforeWebLogout':
        $EventBus->forgetVisitor();
        break;
}
