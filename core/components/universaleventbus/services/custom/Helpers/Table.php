<?php

namespace UniversalEventBus\Helpers;

class Table
{
    public static function name($modx, string $table): string
    {
        $prefix = (string) $modx->getOption('table_prefix', null, 'modx_');
        if (!preg_match('/^[a-zA-Z0-9_]*$/D', $prefix)) {
            throw new \RuntimeException('Invalid MODX table prefix');
        }
        return '`' . $prefix . $table . '`';
    }
}
