<?php

use PHPUnit\Framework\TestCase;
use UniversalEventBus\Helpers\Buyer;
use UniversalEventBus\Helpers\Query;
use UniversalEventBus\Helpers\RequestPolicy;

class RequestPolicyTest extends TestCase
{
    /** @var array */
    private $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
    }

    private function modx(array $options = []): modX
    {
        return new modX(['table_prefix' => 'modx_'] + $options);
    }

    private function address(array $options = []): string
    {
        $modx = $this->modx($options);

        return (new Buyer($modx, new Query($modx)))->request()['ip'];
    }

    /** @return string[] за что посчитано обращение */
    private function buckets(modX $modx): array
    {
        $result = [];
        foreach ($modx->queries as [$sql, $params]) {
            if (strpos($sql, 'INSERT') === 0) {
                $result[] = $params[0];
            }
        }

        return $result;
    }

    public function testKnownAddressIsCounted(): void
    {
        $_SERVER = ['REMOTE_ADDR' => '1.1.1.1'];
        $modx = $this->modx();
        self::assertSame(0, (new RequestPolicy($modx))->reject(['eventName' => 'escClick'], 10));
        $window = intdiv(time(), 60);
        self::assertSame([hash('sha256', 'ip|1.1.1.1|' . $window), hash('sha256', 'session||' . $window)], $this->buckets($modx));
    }

    public function testUnknownAddressCountsOnlySession(): void
    {
        $_SERVER = ['REMOTE_ADDR' => '10.0.0.1'];
        $modx = $this->modx(['ueb_trusted_proxies' => '10.0.0.1']);
        self::assertSame(0, (new RequestPolicy($modx))->reject(['eventName' => 'escClick'], 10));
        self::assertSame([hash('sha256', 'session||' . intdiv(time(), 60))], $this->buckets($modx));
    }

    public function testLimits(): void
    {
        $_SERVER = ['REMOTE_ADDR' => '1.1.1.1'];
        $post = ['eventName' => 'escClick'];
        $limits = static function (int $hits, int $ip, int $session): modX {
            $modx = new modX(['ueb_action_limit_ip' => $ip, 'ueb_action_limit_session' => $session]);
            $modx->hits = $hits;

            return $modx;
        };
        self::assertSame(0, (new RequestPolicy($limits(5, 5, 5)))->reject($post, 10));
        self::assertSame(429, (new RequestPolicy($limits(6, 5, 0)))->reject($post, 10));
        self::assertSame(429, (new RequestPolicy($limits(6, 0, 5)))->reject($post, 10));
        self::assertSame(0, (new RequestPolicy($limits(6, 0, 0)))->reject($post, 10));
    }

    public function testBuyerAddress(): void
    {
        $_SERVER = ['REMOTE_ADDR' => '10.0.0.1'];
        self::assertSame('10.0.0.1', $this->address(['ueb_trusted_proxies' => '10.0.0.1']), 'прокси не передал адрес');
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.1.1.1';
        self::assertSame('1.1.1.1', $this->address(['ueb_trusted_proxies' => '10.0.0.1']));
        $_SERVER = [];
        self::assertSame('', $this->address());
    }
}
