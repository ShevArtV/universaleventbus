<?php
/**
 * Запоминает, что плагин на сайте выключен: запись из архива включила бы его. Возвращает resolvers/resolver.plugin.php.
 * MODX зовёт валидатор несколько раз, в том числе уже после записи плагина, — ранее запомненное не стираем.
 * @var xPDOTransport $transport
 * @var array $options
 */
if ($transport->xpdo && $options[xPDOTransport::PACKAGE_ACTION] !== xPDOTransport::ACTION_UNINSTALL
    && $transport->xpdo->getCount('modPlugin', ['name' => 'UniversalEventBus', 'disabled' => 1])) {
    $transport->xpdo->setOption('universaleventbus.plugin_was_disabled', true);
}
return true;
