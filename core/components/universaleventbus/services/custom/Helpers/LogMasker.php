<?php

namespace UniversalEventBus\Helpers;

/** Прячет персональные данные в контексте журнала. */
class LogMasker
{
    private const FIELDS = '/^((address|profile|user)_)?(fullname|receiver|first_?name|last_?name|username|email|phone|mobilephone|fax'
        . '|address|street|building|entrance|floor|room|metro|index|zip|text_address|comment|order_comment|dob|ip'
        . '|properties|website|photo)$/i';

    public static function mask(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && FieldPolicy::isService($key)) {
                $data[$key] = '***';
            } elseif (is_string($key) && preg_match(self::FIELDS, $key) && !empty($value)) {
                $data[$key] = '***';
            } elseif (is_array($value)) {
                $data[$key] = self::mask($value);
            } elseif (is_string($value)) {
                $data[$key] = self::text($value);
            }
        }
        return $data;
    }

    public static function text(string $text): string
    {
        return (string) preg_replace('/[^\s@\'"<>=:;,]+@[^\s@\'"<>=:;,]+\.[^\s@\'"<>=:;,]+/u', '***@***', $text);
    }
}
