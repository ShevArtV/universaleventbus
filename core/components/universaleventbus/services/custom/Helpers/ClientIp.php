<?php

namespace UniversalEventBus\Helpers;

/**
 * Адрес посетителя. Заголовку CF-Connecting-IP верим, только если запрос пришёл от
 * доверенного прокси: ueb_trusted_proxies — адреса и подсети через запятую, слово
 * cloudflare означает опубликованные подсети Cloudflare.
 */
class ClientIp
{
    private const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public static function detect($modx): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $forwarded = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($forwarded === '' || !filter_var($forwarded, FILTER_VALIDATE_IP)) {
            return $remote;
        }
        $trusted = (string) $modx->getOption('ueb_trusted_proxies', null, 'cloudflare');
        foreach (preg_split('/[\s,]+/', $trusted, -1, PREG_SPLIT_NO_EMPTY) as $rule) {
            foreach (strtolower($rule) === 'cloudflare' ? self::CLOUDFLARE : [$rule] as $network) {
                if (self::matches($remote, $network)) {
                    return $forwarded;
                }
            }
        }
        return $remote;
    }

    public static function matches(string $ip, string $network): bool
    {
        [$base, $bits] = array_pad(explode('/', $network, 2), 2, null);
        $ip = @inet_pton($ip);
        $base = @inet_pton($base);
        if ($ip === false || $base === false || strlen($ip) !== strlen($base)) {
            return false;
        }
        $bits = $bits === null ? strlen($base) * 8 : (int) $bits;
        if ($bits < 0 || $bits > strlen($base) * 8) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        if (strncmp($ip, $base, $bytes) !== 0) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = 0xFF << (8 - $rest) & 0xFF;
        return (ord($ip[$bytes]) & $mask) === (ord($base[$bytes]) & $mask);
    }
}
