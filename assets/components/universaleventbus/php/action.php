<?php
/**
 * @author Arthur Shevchenko (shev.art.v@yandex.ru)
 * @description Плагин для подключения UniversalEventBus.
 * @var \modX $modx
 * @var array $scriptProperties
 */

use UniversalEventBus\EventBus;
use UniversalEventBus\Helpers\RequestPolicy;

$basePath = dirname(__FILE__, 5);
define('MODX_API_MODE', true);
require_once $basePath . '/index.php';
$modx->getService('error', 'error.modError');
$modx->setLogLevel(\modX::LOG_LEVEL_ERROR);

$autoloadPath = $modx->getOption('ueb_autoload_path', null, '/core/components/universaleventbus/services/vendor/autoload.php');

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$respond = static function (bool $success, string $message, int $status = 200) {
    http_response_code($status);
    die(json_encode(['success' => $success, 'message' => $message, 'data' => []]));
};

$path = $basePath . $autoloadPath;
if (!file_exists($path)) {
    $respond(false, 'UniversalEventBus autoload not found');
}
if (empty($_POST['eventName'])) {
    $respond(false, 'No event name');
}
require_once $path;

$policy = new RequestPolicy($modx);
$status = $policy->reject($_POST, (int) ($_SERVER['CONTENT_LENGTH'] ?? 0));
if ($status !== 0) {
    if ($status === 429) {
        header('Retry-After: 60');
    }
    $respond(false, 'Event rejected', $status);
}

// Коннектор стартует в web: дальше событие собирается в контексте страницы — с его настройками,
// плагинами и пользователем. Пределы выше общие: контекст называет браузер.
$context = $policy->context(
    [$_POST['ctx'] ?? '', $_COOKIE[$modx->getOption('ueb_context_cookie_name', null, 'ueb_context')] ?? ''],
    (string) $modx->context->get('key')
);
$modx->switchContext($context);

$EventBus = new EventBus($modx, $policy->properties($_POST));
$pushed = $EventBus->handleEvent($_POST['eventName']);
$respond($pushed, $pushed ? 'Event add' : 'Event rejected');
