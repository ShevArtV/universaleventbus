<?php

namespace UniversalEventBus\Helpers;

/**
 * Сеанс только для чтения: до конца запроса ничего в него не записывается.
 *
 * MODX хранит сеанс в базе без блокировки, а закрытие с записью сохраняет снимок, прочитанный
 * в начале запроса, и стирает то, что за это время записал другой запрос (оформление заказа).
 * session_abort() одного мало: плагин сайта может открыть сеанс снова. Тогда он получит тот же
 * снимок, а запись не попадёт в хранилище.
 */
final class ReadOnlySession implements
    \SessionHandlerInterface,
    \SessionIdInterface,
    \SessionUpdateTimestampHandlerInterface
{
    private string $id;

    private string $data;

    private function __construct(string $id, string $data)
    {
        $this->id = $id;
        $this->data = $data;
    }

    /** $_SESSION и session_id() остаются доступны. */
    public static function enable(): void
    {
        // Плагин уже закрыл сеанс: снимок берётся из хранилища.
        if (session_status() === PHP_SESSION_NONE && session_id() !== '' && !headers_sent()) {
            ini_set('session.use_cookies', '0');
            session_start();
        }
        $data = '';
        if (session_status() === PHP_SESSION_ACTIVE) {
            $data = (string) session_encode();
            session_abort();
        }
        // После отправки заголовков PHP не даёт ни сменить обработчик, ни открыть сеанс снова.
        if (!headers_sent()) {
            // Иначе session_start() плагина отправит куку с id, который другой запрос уже мог сменить.
            ini_set('session.use_cookies', '0');
            // Иначе session_start() после отправки ответа откажет и очистит $_SESSION: заголовки кэша уже не отправить.
            ini_set('session.cache_limiter', '');
            session_set_save_handler(new self((string) session_id(), $data), false);
        }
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
        return $this->data;
    }

    public function write($id, $data): bool
    {
        return true;
    }

    public function destroy($id): bool
    {
        return true;
    }

    public function gc($max_lifetime): int
    {
        return 0;
    }

    /** Прежний id: новый ушёл бы в куку без данных в хранилище, и посетитель потерял бы вход. */
    public function create_sid(): string
    {
        return $this->id !== '' ? $this->id : bin2hex(random_bytes(16));
    }

    public function validateId($id): bool
    {
        return true;
    }

    public function updateTimestamp($id, $data): bool
    {
        return true;
    }
}
