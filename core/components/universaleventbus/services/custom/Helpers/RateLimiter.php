<?php

namespace UniversalEventBus\Helpers;

/** Счётчик обращений за минуту в таблице ueb_counters. */
class RateLimiter
{
    private const WINDOW = 60;

    /** @var object modX */
    private $modx;

    public function __construct($modx)
    {
        $this->modx = $modx;
    }

    /** true — обращение в пределах; предел 0 — без ограничения. */
    public function hit(string $subject, int $limit): bool
    {
        if ($limit <= 0) {
            return true;
        }
        $table = Table::name($this->modx, 'ueb_counters');
        $window = intdiv(time(), self::WINDOW);
        $bucket = hash('sha256', $subject . '|' . $window);

        $stmt = $this->modx->prepare("INSERT INTO {$table} (`bucket`, `hits`, `expires_at`) VALUES (?, 1, ?)
            ON DUPLICATE KEY UPDATE `hits` = `hits` + 1");
        if (!$stmt || !$stmt->execute([$bucket, ($window + 1) * self::WINDOW])) {
            return true;
        }
        $stmt = $this->modx->prepare("SELECT `hits` FROM {$table} WHERE `bucket` = ?");
        $hits = $stmt && $stmt->execute([$bucket]) ? (int) $stmt->fetchColumn() : 0;
        if ($hits === 1) {
            $stmt = $this->modx->prepare("DELETE FROM {$table} WHERE `expires_at` < ? LIMIT 200");
            $stmt && $stmt->execute([time()]);
        }
        return $hits <= $limit;
    }
}
