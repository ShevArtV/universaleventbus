<?php
/**
 * @var modxBuilder $this
 * @var string $namespace
 *
 * Настройки пакета: ключ => [значение, тип поля, раздел]. Список статический, чтобы состав
 * и значения по умолчанию не зависели от базы стенда, на котором идёт сборка.
 */

$definitions = array(
    'ueb_allowed_templates' => array('', 'textfield', 'ueb_main'),
    'ueb_close_classes' => array('d-none', 'textfield', 'ueb_main'),
    'ueb_navigation_timeout' => array('1200', 'numberfield', 'ueb_main'),
    'ueb_open_classes' => array('active,open,show', 'textfield', 'ueb_main'),
    'ueb_sse_retry' => array('2000', 'numberfield', 'ueb_main'),
    'ueb_translit' => array('', 'textfield', 'ueb_main'),
    'ueb_action_url' => array('/assets/components/universaleventbus/php/action.php', 'textfield', 'ueb_path'),
    'ueb_autoload_path' => array('/core/components/universaleventbus/services/vendor/autoload.php', 'textfield', 'ueb_path'),
    'ueb_frontend_js' => array('/assets/components/universaleventbus/js/eventbus.js', 'textfield', 'ueb_path'),
    'ueb_sse_handler_path' => array('/assets/components/universaleventbus/php/ssehandler.php', 'textfield', 'ueb_path'),
    'ueb_cache' => array('1', 'combo-boolean', 'ueb_switch'),
    'ueb_cart_event_status' => array('1', 'combo-boolean', 'ueb_switch'),
    'ueb_debug' => array('1', 'combo-boolean', 'ueb_switch'),
    'ueb_log_level' => array('error', 'textfield', 'ueb_switch'),
    'ueb_cursor_poll_initial' => array('2000', 'textfield', 'ueb_transport'),
    'ueb_cursor_poll_max' => array('30000', 'textfield', 'ueb_transport'),
    'ueb_event_batch_size' => array('100', 'textfield', 'ueb_transport'),
    'ueb_event_ttl' => array('300', 'textfield', 'ueb_transport'),
    'ueb_stream_duration' => array('30', 'textfield', 'ueb_transport'),
    'ueb_stream_heartbeat' => array('10', 'textfield', 'ueb_transport'),
    'ueb_stream_idle_timeout' => array('30000', 'textfield', 'ueb_transport'),
    'ueb_stream_read_interval' => array('1000', 'textfield', 'ueb_transport'),
    'ueb_transport' => array('adaptive', 'textfield', 'ueb_transport'),
    'ueb_transport_start' => array('immediate', 'textfield', 'ueb_transport'),
    'ueb_stream_limit' => array('5', 'numberfield', 'ueb_transport'),
    'ueb_public_fields' => array('', 'textfield', 'ueb_limits'),
    'ueb_allowed_events' => array('', 'textfield', 'ueb_limits'),
    'ueb_action_limit_session' => array('300', 'numberfield', 'ueb_limits'),
    'ueb_action_limit_ip' => array('1500', 'numberfield', 'ueb_limits'),
    'ueb_action_max_bytes' => array('65536', 'numberfield', 'ueb_limits'),
    'ueb_event_max_bytes' => array('262144', 'numberfield', 'ueb_limits'),
    'ueb_max_products' => array('100', 'numberfield', 'ueb_limits'),
    'ueb_trusted_proxies' => array('cloudflare', 'textfield', 'ueb_limits'),
    'ueb_ip_header' => array('', 'textfield', 'ueb_limits'),
);

$settings = array();
foreach ($definitions as $key => $definition) {
    /** @var modSystemSetting $setting */
    $setting = $this->modx->newObject('modSystemSetting');
    $setting->fromArray(array(
        'key' => $key,
        'value' => $definition[0],
        'xtype' => $definition[1],
        'namespace' => $namespace,
        'area' => $definition[2],
    ), '', true, true);
    $settings[] = $setting;
}

unset($definitions, $definition, $key, $setting);

return $settings;
