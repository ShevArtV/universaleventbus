<?php
/**
 * @var modxBuilder $this
 * @var string $categoryName
 *
 * Плагин пакета. Список событий статический и обязан совпадать со switch в
 * elements/plugins/universaleventbus.php.
 */

// Порядок задаётся только при первой установке: addPluginsToCategory() существующие события не меняет.
$events = array(
    'OnLoadWebDocument' => 9999999,
    'OnCacheUpdate' => 0,
    'OnBeforeWebLogout' => 0,
    'msOnCreateOrder' => 0,
);

$pluginEvents = array();
foreach ($events as $eventName => $priority) {
    /** @var modPluginEvent $pluginEvent */
    $pluginEvent = $this->modx->newObject('modPluginEvent');
    $pluginEvent->fromArray(array(
        'event' => $eventName,
        'priority' => $priority,
        'propertyset' => 0,
    ), '', true, true);
    $pluginEvents[] = $pluginEvent;
}

$file = 'core/components/universaleventbus/elements/plugins/universaleventbus.php';
/** @var modPlugin $plugin */
$plugin = $this->modx->newObject('modPlugin');
$plugin->fromArray(array(
    'name' => $categoryName,
    'description' => '',
    'plugincode' => trim(str_replace('<?php', '', file_get_contents($this->modx->getOption('base_path') . $file))),
    'static' => 1,
    'static_file' => $file,
    'source' => 1,
), '', true, true);
$plugin->addMany($pluginEvents);

unset($events, $eventName, $priority, $pluginEvents, $pluginEvent, $file);

return array($plugin);
