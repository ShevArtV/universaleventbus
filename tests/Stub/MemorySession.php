<?php

/** Хранилище сеансов вместо базы MODX: без блокировки, запись заменяет данные целиком. */
class MemorySession implements SessionHandlerInterface
{
    /** @var array<string, string> */
    public static array $rows = [];

    public static function start(string $id): void
    {
        session_set_save_handler(new self(), true);
        session_id($id);
        session_start();
    }

    public function open($path, $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read($id): string
    {
        return self::$rows[$id] ?? '';
    }

    public function write($id, $data): bool
    {
        self::$rows[$id] = $data;
        return true;
    }

    public function destroy($id): bool
    {
        unset(self::$rows[$id]);
        return true;
    }

    public function gc($max_lifetime): int
    {
        return 0;
    }
}
