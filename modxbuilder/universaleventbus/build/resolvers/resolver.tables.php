<?php

/** @var xPDOTransport $transport */
/** @var array $options */
/** @var modX $modx */

if (!$transport->xpdo) {
    return false;
}

$modx =& $transport->xpdo;
$prefix = (string) $modx->getOption('table_prefix', null, 'modx_');
if (!preg_match('/^[a-zA-Z0-9_]+$/', $prefix)) {
    $modx->log(modX::LOG_LEVEL_ERROR, '[UniversalEventBus] Invalid table prefix');
    return false;
}

$table = '`' . $prefix . 'ueb_events`';
$counters = '`' . $prefix . 'ueb_counters`';
$streams = '`' . $prefix . 'ueb_streams`';

switch ($options[xPDOTransport::PACKAGE_ACTION]) {
    case xPDOTransport::ACTION_INSTALL:
    case xPDOTransport::ACTION_UPGRADE:
        // The counters table appeared in 1.5.0 together with the current event format.
        $found = $modx->query('SHOW TABLES LIKE ' . $modx->quote($prefix . 'ueb_counters'));
        $sameFormat = $found && $found->fetchColumn() !== false;
        if ($found) {
            $found->closeCursor();
        }
        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `branch_hash` CHAR(64) NOT NULL,
            `event_id` CHAR(32) NOT NULL,
            `payload` MEDIUMTEXT NOT NULL,
            `created_at` INT UNSIGNED NOT NULL,
            `expires_at` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `event_id` (`event_id`),
            KEY `branch_cursor` (`branch_hash`, `id`),
            KEY `expires_at` (`expires_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        if ($modx->exec($sql) === false) {
            $modx->log(modX::LOG_LEVEL_ERROR, '[UniversalEventBus] Could not create cursor event store');
            return false;
        }
        // Counters and stream slots are short-lived: losing them on a restart is fine.
        $created = $modx->exec("CREATE TABLE IF NOT EXISTS {$counters} (
            `bucket` CHAR(64) NOT NULL,
            `hits` INT UNSIGNED NOT NULL,
            `expires_at` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`bucket`),
            KEY `expires_at` (`expires_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") !== false
            && $modx->exec("CREATE TABLE IF NOT EXISTS {$streams} (
            `slot` INT UNSIGNED NOT NULL,
            `owner` CHAR(64) NOT NULL DEFAULT '',
            `token` CHAR(32) NOT NULL DEFAULT '',
            `expires_at` INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (`slot`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") !== false;
        if (!$created) {
            $modx->log(modX::LOG_LEVEL_ERROR, '[UniversalEventBus] Could not create service tables');
            return false;
        }
        // Undelivered events of versions before 1.5.0 have another set of fields; newer ones are kept.
        if (!$sameFormat) {
            $modx->exec("DELETE FROM {$table}");
        }
        $modx->getCacheManager()->clean([xPDO::OPT_CACHE_KEY => 'eventbus']);
        break;

    case xPDOTransport::ACTION_UNINSTALL:
        if ($modx->exec("DROP TABLE IF EXISTS {$table}, {$counters}, {$streams}") === false) {
            $modx->log(modX::LOG_LEVEL_ERROR, '[UniversalEventBus] Could not drop cursor event store');
            return false;
        }
        break;
}

return true;
