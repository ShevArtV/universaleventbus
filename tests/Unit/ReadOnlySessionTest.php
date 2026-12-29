<?php

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use UniversalEventBus\Helpers\ReadOnlySession;

#[RunTestsInSeparateProcesses]
class ReadOnlySessionTest extends TestCase
{
    private const ID = 'visitor0123456789abcdef';
    private const CART = 'cart|s:4:"full";';
    private const ORDER = 'cart|s:5:"empty";order|i:15;';

    protected function setUp(): void
    {
        MemorySession::$rows = [self::ID => self::CART];
    }

    /** Оформление заказа сохраняет сеанс, пока идёт опрос. */
    private function checkout(): void
    {
        MemorySession::$rows[self::ID] = self::ORDER;
    }

    public function testParallelWriteSurvives(): void
    {
        MemorySession::start(self::ID);
        $this->checkout();
        ReadOnlySession::enable();
        self::assertSame(PHP_SESSION_NONE, session_status());
        self::assertSame(['cart' => 'full'], $_SESSION);
        self::assertSame(self::ID, session_id());
        session_write_close();
        self::assertSame([self::ID => self::ORDER], MemorySession::$rows);
    }

    public function testReopenedSessionSeesSnapshotAndWritesNothing(): void
    {
        MemorySession::start(self::ID);
        $this->checkout();
        ReadOnlySession::enable();
        $_SESSION = [];
        self::assertTrue(session_start());
        self::assertSame(['cart' => 'full'], $_SESSION);
        $_SESSION['plugin'] = 1;
        self::assertTrue(session_write_close());

        session_start();
        self::assertArrayNotHasKey('plugin', $_SESSION);
        self::assertTrue(session_write_close(), 'данные не менялись: обновляется только время');
        self::assertSame(self::ID, session_id());
        self::assertSame([self::ID => self::ORDER], MemorySession::$rows);
    }

    public function testDestroyAndCleanupKeepStoredSession(): void
    {
        MemorySession::start(self::ID);
        ReadOnlySession::enable();
        session_start();
        self::assertSame(0, session_gc());
        self::assertTrue(session_destroy());
        self::assertSame([self::ID => self::CART], MemorySession::$rows);
    }

    public function testRegeneratedIdStaysTheSame(): void
    {
        MemorySession::start(self::ID);
        ReadOnlySession::enable();
        session_start();
        self::assertTrue(session_regenerate_id(true));
        self::assertSame(self::ID, session_id());
        session_write_close();
        self::assertSame([self::ID => self::CART], MemorySession::$rows);
    }

    /** Другой запрос мог сменить id: кука с прежним вернула бы посетителя в старый сеанс. */
    public function testReopenedSessionSendsNoCookie(): void
    {
        ini_set('session.use_cookies', '1');
        MemorySession::start(self::ID);
        ReadOnlySession::enable();
        session_start();
        self::assertSame(self::ID, session_id());
        self::assertSame('0', ini_get('session.use_cookies'));
        session_write_close();
    }

    public function testStrictModeKeepsId(): void
    {
        MemorySession::$rows = [];
        MemorySession::start(self::ID);
        ReadOnlySession::enable();
        ini_set('session.use_strict_mode', '1');
        session_start();
        self::assertSame(self::ID, session_id());
        session_write_close();
        self::assertSame([], MemorySession::$rows);
    }

    public function testSessionClosedByPluginIsReadAgain(): void
    {
        ini_set('session.use_cookies', '1');
        MemorySession::start(self::ID);
        session_abort();
        $this->checkout();
        ReadOnlySession::enable();
        self::assertSame(['1', '0'], MemorySession::$cookies, 'повторное открытие не отправляет куку с прежним id');
        self::assertSame(PHP_SESSION_NONE, session_status());
        $_SESSION = [];
        session_start();
        self::assertSame(['cart' => 'empty', 'order' => 15], $_SESSION);
        session_write_close();
        self::assertSame([self::ID => self::ORDER], MemorySession::$rows);
    }

    public function testVisitorWithoutSession(): void
    {
        session_set_save_handler(new MemorySession(), true);
        ReadOnlySession::enable();
        self::assertSame(PHP_SESSION_NONE, session_status());
        self::assertSame('', session_id());
        self::assertTrue(session_start());
        self::assertSame([], $_SESSION);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', (string) session_id());
        $_SESSION['plugin'] = 1;
        session_write_close();
        self::assertSame([self::ID => self::CART], MemorySession::$rows);
    }

    /** Плагин впервые открывает сеанс при завершении запроса, когда ответ уже ушёл. */
    public function testSessionOpenedAfterResponseSeesData(): void
    {
        MemorySession::start(self::ID);
        $this->checkout();
        ReadOnlySession::enable();
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        echo ' ';
        flush();
        self::assertTrue(headers_sent());
        ob_start();
        $errors = [];
        set_error_handler(static function (int $level, string $message) use (&$errors): bool {
            $errors[] = $message;
            return true;
        });
        $started = session_start();
        restore_error_handler();
        self::assertSame([], $errors);
        self::assertTrue($started);
        self::assertSame(['cart' => 'full'], $_SESSION);
        self::assertSame(self::ID, session_id());
        $_SESSION['plugin'] = 1;
        session_write_close();
        self::assertSame([self::ID => self::ORDER], MemorySession::$rows);
    }

    public function testHeadersAlreadySent(): void
    {
        MemorySession::start(self::ID);
        $this->checkout();
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        echo ' ';
        flush();
        self::assertTrue(headers_sent());
        ob_start();
        $errors = [];
        set_error_handler(static function (int $level, string $message) use (&$errors): bool {
            $errors[] = $message;
            return true;
        });
        ReadOnlySession::enable();
        self::assertSame([], $errors);
        self::assertSame(PHP_SESSION_NONE, session_status());
        ReadOnlySession::enable();
        self::assertSame([], $errors, 'повторный вызов при закрытом сеансе');
        restore_error_handler();
        self::assertSame([self::ID => self::ORDER], MemorySession::$rows);
    }
}
