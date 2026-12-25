<?php
/**
 * После обновления MODX считает записи пакета существовавшими до него и при удалении оставляет.
 * Режим «восстановить прежнюю версию» не трогаем. Таблицы с данными сайта этот резолвер не удаляет.
 *
 * @var xPDOTransport $transport
 * @var array $options
 */
if (!$transport->xpdo || $options[xPDOTransport::PACKAGE_ACTION] !== xPDOTransport::ACTION_UNINSTALL) {
    return true;
}
$mode = isset($options[xPDOTransport::PREEXISTING_MODE]) ? (int)$options[xPDOTransport::PREEXISTING_MODE] : 0;
if ($mode === xPDOTransport::RESTORE_PREEXISTING) {
    return true;
}
$events = [];
foreach ($transport->vehicles as $vehicle) {
    if ($vehicle['class'] === 'modEvent') {
        $events[] = $vehicle['native_key'];
    }
}
$records = [
    'modPlugin' => ['name:IN' => ['UniversalEventBus']],
    'modMenu' => ['namespace' => 'universaleventbus'],
    'modSystemSetting' => ['namespace' => 'universaleventbus'],
    'modContextSetting' => ['namespace' => 'universaleventbus'],
    'modCategory' => ['category' => 'UniversalEventBus'],
    'modNamespace' => ['name' => 'universaleventbus'],
];
if ($events) {
    $records['modEvent'] = ['name:IN' => $events];
}
foreach ($records as $class => $where) {
    foreach ($transport->xpdo->getCollection($class, $where) as $record) {
        $record->remove();
    }
}

return true;
