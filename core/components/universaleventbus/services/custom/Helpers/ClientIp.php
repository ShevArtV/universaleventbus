<?php

namespace UniversalEventBus\Helpers;

/**
 * Адрес посетителя. Заголовку прокси верим, только если запрос пришёл с адреса из ueb_trusted_proxies: адреса и подсети
 * через запятую, слово cloudflare — опубликованные подсети Cloudflare. Берётся самый правый адрес заголовка, которого
 * в списке нет: его дописал свой прокси, а всё левее мог прислать посетитель.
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

    /**
     * @param \modX $modx
     * @return string пусто — достоверный адрес не определить: доверенный прокси его не передал
     */
    public static function detect($modx): string
    {
        return (string) self::resolve(
            $_SERVER,
            (string) $modx->getOption('ueb_trusted_proxies', null, 'cloudflare'),
            (string) $modx->getOption('ueb_ip_header', null, '')
        );
    }

    /**
     * @param array $server $_SERVER
     * @param string $proxies адреса и подсети CIDR через запятую
     * @param string $header имя в $_SERVER; пусто — HTTP_X_FORWARDED_FOR
     * @return string|null null — достоверный адрес не определить
     */
    public static function resolve(array $server, string $proxies, string $header = ''): ?string
    {
        $remote = self::normalize((string)($server['REMOTE_ADDR'] ?? ''));
        $trusted = self::parseList($proxies);
        if (!$trusted || $remote === '' || !self::inList($remote, $trusted)) {
            return $remote !== '' ? $remote : null;
        }
        // Cloudflare сам ставит CF-Connecting-IP; от других прокси этот заголовок мог прийти и от посетителя
        if (trim($header) === '' && !empty($server['HTTP_CF_CONNECTING_IP']) && self::inList($remote, self::CLOUDFLARE)) {
            $header = 'HTTP_CF_CONNECTING_IP';
        }
        foreach (array_reverse(explode(',', (string)($server[trim($header) ?: 'HTTP_X_FORWARDED_FOR'] ?? ''))) as $item) {
            $ip = self::normalize($item);
            if ($ip !== '' && !self::inList($ip, $trusted)) {
                return $ip;
            }
        }

        return null;
    }

    /**
     * @param string $value
     * @return string нормализованный IP или ''
     */
    private static function normalize(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        // [2001:db8::1]:443 → 2001:db8::1
        if ($value[0] === '[') {
            $end = strpos($value, ']');
            if ($end !== false) {
                $value = substr($value, 1, $end - 1);
            }
        } elseif (substr_count($value, ':') === 1) {
            // 1.2.3.4:5678 → 1.2.3.4 (единственное двоеточие — порт у IPv4)
            $value = substr($value, 0, strpos($value, ':'));
        }
        // IPv4 на общем с IPv6 сокете приходит как ::ffff:1.2.3.4
        $value = (string)preg_replace('/^::ffff:(?=\d+\.)/i', '', $value);

        return filter_var($value, FILTER_VALIDATE_IP) !== false ? $value : '';
    }

    /**
     * @param string $list
     * @return string[]
     */
    private static function parseList(string $list): array
    {
        $result = [];
        foreach (preg_split('/[\s,]+/', $list, -1, PREG_SPLIT_NO_EMPTY) as $item) {
            array_push($result, ...(strtolower($item) === 'cloudflare' ? self::CLOUDFLARE : [$item]));
        }

        return $result;
    }

    /**
     * @param string $ip
     * @param string[] $list IP или CIDR
     * @return bool
     */
    private static function inList(string $ip, array $list): bool
    {
        foreach ($list as $entry) {
            if (self::matches($ip, $entry)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string $ip
     * @param string $entry
     * @return bool
     */
    private static function matches(string $ip, string $entry): bool
    {
        if (strpos($entry, '/') === false) {
            return $ip === $entry;
        }
        list($subnet, $bits) = explode('/', $entry, 2);
        // «10.0.0.1/» и «10.0.0.1/abc» — опечатка, а не подсеть /0
        if (!ctype_digit($bits)) {
            return false;
        }
        $bits = (int)$bits;
        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }
        $maxBits = strlen($ipBin) * 8;
        if ($bits > $maxBits) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        $rem = $bits % 8;
        if ($bytes > 0 && strncmp($ipBin, $subnetBin, $bytes) !== 0) {
            return false;
        }
        if ($rem === 0) {
            return true;
        }
        $mask = chr((0xff << (8 - $rem)) & 0xff);
        return (ord($ipBin[$bytes]) & ord($mask)) === (ord($subnetBin[$bytes]) & ord($mask));
    }
}
