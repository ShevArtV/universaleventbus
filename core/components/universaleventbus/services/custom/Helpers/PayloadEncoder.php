<?php

namespace UniversalEventBus\Helpers;

/**
 * Готовит событие к отправке в браузер: служебных полей в нём нет, идентификатор сеанса
 * заменён постоянным псевдонимом посетителя.
 */
class PayloadEncoder
{
    /**
     * @param string[] $secrets идентификаторы сеансов кроме текущего
     * @return string|null null — событие не кодируется или больше ueb_event_max_bytes
     */
    public static function encode($modx, array $payload, array $secrets = []): ?string
    {
        $limit = (int) $modx->getOption('ueb_event_max_bytes', null, 262144);
        $json = self::toJson($modx, $payload, $secrets);
        if ($json !== null && $limit > 0 && strlen($json) > $limit) {
            // Готовые данные потребителей важнее исходных: по ним работает аналитика.
            $json = self::toJson($modx, FieldPolicy::envelope($payload), $secrets);
        }
        return $json !== null && $limit > 0 && strlen($json) > $limit ? null : $json;
    }

    private static function toJson($modx, array $payload, array $secrets): ?string
    {
        $json = json_encode(
            FieldPolicy::withoutService($payload),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($json === false) {
            return null;
        }
        $secrets[] = (string) session_id();
        foreach (array_unique($secrets) as $secret) {
            // Короткая строка — не идентификатор сеанса, а имя ветки, заданное плагином сайта.
            if (is_string($secret) && strlen($secret) >= 16) {
                $json = str_replace($secret, self::visitorId($modx, $secret), $json);
            }
        }
        return $json;
    }

    /** Постоянный в пределах сеанса идентификатор посетителя: сам сеанс по нему не восстановить. */
    public static function visitorId($modx, string $sessionId): string
    {
        if ($sessionId === '') {
            return '';
        }
        $key = 'ueb-visitor|' . ($modx->site_id ?? '') . '|' . $modx->getOption('table_prefix', null, '');
        return substr(hash_hmac('sha256', $sessionId, $key), 0, 32);
    }
}
