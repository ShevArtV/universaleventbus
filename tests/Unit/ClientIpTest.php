<?php

use UniversalEventBus\Helpers\ClientIp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ClientIpTest extends TestCase
{
    public static function addresses(): array
    {
        return [
            'списка нет — заголовок не важен' => ['', '203.0.113.5', '1.1.1.1', '203.0.113.5'],
            'запрос не от прокси' => ['10.0.0.1', '203.0.113.5', '1.1.1.1', '203.0.113.5'],
            'запрос от прокси' => ['10.0.0.1', '10.0.0.1', '1.1.1.1', '1.1.1.1'],
            'подделанный адрес слева не берётся' => ['10.0.0.0/8', '10.0.0.1', '6.6.6.6, 1.1.1.1', '1.1.1.1'],
            'цепочка прокси' => ['10.0.0.0/8, 192.0.2.1', '10.0.0.1', '1.1.1.1, 192.0.2.1, 10.2.3.4', '1.1.1.1'],
            'граница подсети' => ['10.0.0.0/30', '10.0.0.4', '1.1.1.1', '10.0.0.4'],
            'внутри подсети' => ['10.0.0.0/30', '10.0.0.3', '1.1.1.1', '1.1.1.1'],
            'IPv6' => ['2001:db8::/32', '2001:db8::1', '2001:db9::7', '2001:db9::7'],
            'прокси без заголовка' => ['10.0.0.1', '10.0.0.1', null, null],
            'пустые и нечитаемые звенья пропускаются' => ['10.0.0.1', '10.0.0.1', '1.1.1.1, abc, ', '1.1.1.1'],
            'адрес с портом' => ['10.0.0.1', '10.0.0.1', '1.1.1.1:8080', '1.1.1.1'],
            'IPv6 в скобках' => ['10.0.0.1', '10.0.0.1', '[2001:db9::7]:443', '2001:db9::7'],
            'подсеть из одного адреса' => ['10.0.0.1/32', '10.0.0.1', '1.1.1.1', '1.1.1.1'],
            'все адреса доверенные' => ['0.0.0.0/0', '10.0.0.1', '1.1.1.1', null],
            'подсеть длиннее адреса не подходит' => ['10.0.0.1/33', '10.0.0.1', '1.1.1.1', '10.0.0.1'],
            'отрицательная подсеть не подходит' => ['10.0.0.1/-1', '10.0.0.1', '1.1.1.1', '10.0.0.1'],
            'опечатка в маске не доверяет всем' => ['10.0.0.9/abc, 10.0.0.9/', '10.0.0.1', '1.1.1.1', '10.0.0.1'],
            'подсеть другого семейства не подходит' => ['2001:db8::/32', '10.0.0.1', '1.1.1.1', '10.0.0.1'],
            'нечитаемая подсеть не подходит' => ['abc/8', '10.0.0.1', '1.1.1.1', '10.0.0.1'],
            'мусор в заголовке' => ['10.0.0.1', '10.0.0.1', 'abc', null],
            'пустое звено в середине' => ['10.0.0.1', '10.0.0.1', '6.6.6.6, , 1.1.1.1', '1.1.1.1'],
            'подсеть с лишней чертой не подходит' => ['10.0.0.0/8/8', '10.0.0.1', '1.1.1.1', '10.0.0.1'],
            'все адреса IPv6 не доверяют IPv4' => ['::/0', '10.0.0.1', '1.1.1.1', '10.0.0.1'],
            'IPv4 в записи IPv6' => ['10.0.0.1', '::ffff:10.0.0.1', '::FFFF:1.1.1.1', '1.1.1.1'],
            'прокси и пробелы в списке' => [' 192.0.2.1 , 10.0.0.1 ', '10.0.0.1', ' 1.1.1.1 ', '1.1.1.1'],
            'адреса запроса нет' => ['10.0.0.1', '', '1.1.1.1', null],
        ];
    }

    #[DataProvider('addresses')]
    public function testResolve(string $trusted, string $remote, ?string $forwarded, ?string $expected): void
    {
        $server = ['REMOTE_ADDR' => $remote];
        if ($forwarded !== null) {
            $server['HTTP_X_FORWARDED_FOR'] = $forwarded;
        }
        self::assertSame($expected, ClientIp::resolve($server, $trusted));
    }

    public function testHeader(): void
    {
        $server = ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1', 'HTTP_X_REAL_IP' => '2.2.2.2'];
        self::assertSame('2.2.2.2', ClientIp::resolve($server, '10.0.0.1', ' HTTP_X_REAL_IP '));
        self::assertSame('1.1.1.1', ClientIp::resolve($server, '10.0.0.1', ' '));
        self::assertNull(ClientIp::resolve([], '10.0.0.1'));
    }

    public function testCloudflare(): void
    {
        $server = ['REMOTE_ADDR' => '173.245.48.5', 'HTTP_CF_CONNECTING_IP' => '2.2.2.2', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1'];
        self::assertSame('2.2.2.2', ClientIp::resolve($server, 'cloudflare'));
        self::assertSame('2.2.2.2', ClientIp::resolve($server, '10.0.0.1, CloudFlare'));
        self::assertSame('1.1.1.1', ClientIp::resolve($server, 'cloudflare', 'HTTP_X_FORWARDED_FOR'));
        self::assertSame('173.245.48.5', ClientIp::resolve($server, '10.0.0.1'));
        self::assertSame('1.1.1.1', ClientIp::resolve(['REMOTE_ADDR' => '10.0.0.1'] + $server, 'cloudflare,10.0.0.1'));
        self::assertSame('2.2.2.2', ClientIp::resolve(['REMOTE_ADDR' => '10.0.0.1'] + $server, '10.0.0.1', 'HTTP_CF_CONNECTING_IP'));
        self::assertSame('2.2.2.2', ClientIp::resolve($server, 'cloudflare', ' '));
        unset($server['HTTP_CF_CONNECTING_IP']);
        self::assertSame('1.1.1.1', ClientIp::resolve($server, 'cloudflare'));
    }

    public function testDetectReadsSettings(): void
    {
        $before = $_SERVER;
        $_SERVER = ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_REAL_IP' => '2.2.2.2'];
        try {
            self::assertSame('10.0.0.1', ClientIp::detect(new modX()));
            self::assertSame('', ClientIp::detect(new modX(['ueb_trusted_proxies' => '10.0.0.1'])));
            self::assertSame('2.2.2.2', ClientIp::detect(new modX(['ueb_trusted_proxies' => '10.0.0.1', 'ueb_ip_header' => 'HTTP_X_REAL_IP'])));
        } finally {
            $_SERVER = $before;
        }
    }
}
