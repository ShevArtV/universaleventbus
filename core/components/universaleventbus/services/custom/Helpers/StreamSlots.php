<?php

namespace UniversalEventBus\Helpers;

/**
 * Места для одновременных SSE-потоков: не больше ueb_stream_limit на сайт, одно на сеанс.
 *
 * Место — пронумерованная строка ueb_streams, занимается одним UPDATE, поэтому предел
 * точный при любом числе одновременных запросов. Новый поток сеанса забирает место у
 * прежнего. Поток, оборванный без освобождения, теряет место по сроку.
 */
class StreamSlots
{
    /** @var object modX */
    private $modx;

    private string $table;

    private string $token = '';

    public function __construct($modx)
    {
        $this->modx = $modx;
        $this->table = Table::name($modx, 'ueb_streams');
    }

    public function acquire(string $branch, int $limit, int $ttl): bool
    {
        $limit = min(1000, $limit);
        if ($limit <= 0 || $branch === '') {
            return false;
        }
        $this->token = bin2hex(random_bytes(16));
        if ($this->take($branch, $limit, $ttl)) {
            return true;
        }
        if ($this->addMissing($limit) && $this->take($branch, $limit, $ttl)) {
            return true;
        }
        $this->token = '';
        return false;
    }

    /** Место всё ещё за этим потоком (не занято новым потоком того же сеанса). */
    public function isHeld(): bool
    {
        $stmt = $this->modx->prepare("SELECT 1 FROM {$this->table} WHERE `token` = ? LIMIT 1");
        return $this->token !== '' && $stmt && $stmt->execute([$this->token]) && (bool) $stmt->fetchColumn();
    }

    public function release(): void
    {
        if ($this->token === '') {
            return;
        }
        $stmt = $this->modx->prepare("UPDATE {$this->table} SET `expires_at` = 0, `owner` = '', `token` = '' WHERE `token` = ?");
        $stmt && $stmt->execute([$this->token]);
        $this->token = '';
    }

    /** @phpstan-impure */
    private function take(string $branch, int $limit, int $ttl): bool
    {
        $owner = hash('sha256', $branch);
        $stmt = $this->modx->prepare("UPDATE {$this->table} SET `token` = ?, `owner` = ?, `expires_at` = ?
            WHERE `slot` <= ? AND (`expires_at` < ? OR `owner` = ?)
            ORDER BY (`owner` = ?) DESC, `slot` LIMIT 1");
        return $stmt
            && $stmt->execute([$this->token, $owner, time() + $ttl, $limit, time(), $owner, $owner])
            && $stmt->rowCount() === 1;
    }

    private function addMissing(int $limit): bool
    {
        $stmt = $this->modx->query("SELECT COUNT(*) FROM {$this->table}");
        if (!$stmt || (int) $stmt->fetchColumn() >= $limit) {
            return false;
        }
        return (bool) $this->modx->exec(
            "INSERT IGNORE INTO {$this->table} (`slot`) VALUES (" . implode('),(', range(1, $limit)) . ')'
        );
    }
}
