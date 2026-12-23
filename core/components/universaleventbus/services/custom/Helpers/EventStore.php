<?php

namespace UniversalEventBus\Helpers;

/**
 * Local cursor-based storage for browser deliveries.
 *
 * The monotonically increasing database id is the transport cursor. The
 * public eventId remains part of the payload and is used for deduplication by
 * consumers.
 */
class EventStore
{
    /** @var \modX */
    private \modX $modx;

    /** @var string */
    private string $table;

    /** @var Logging */
    private Logging $logging;

    public function __construct(\modX $modx)
    {
        $this->modx = $modx;
        $this->logging = new Logging(
            $modx,
            (bool) $modx->getOption('ueb_debug', null, true),
            $modx->getOption('ueb_log_level', null, 'error')
        );

        $this->table = Table::name($modx, 'ueb_events');
    }

    /**
     * @param string[] $secrets идентификаторы сеансов, которых в событии быть не должно
     * @return int|null Inserted cursor or null when the event was not stored.
     */
    public function publish(string $branch, array $payload, int $ttl, array $secrets = []): ?int
    {
        if ($branch === '' || empty($payload)) {
            $this->logging->write(__METHOD__, 'Branch or payload is empty', [], false, 'warning', 'queue');
            return null;
        }

        $encoded = PayloadEncoder::encode($this->modx, $payload, array_merge($secrets, [$branch]));
        if ($encoded === null) {
            $this->logging->write(
                __METHOD__,
                'Could not encode event payload or it is over ueb_event_max_bytes',
                ['json_error' => json_last_error_msg()],
                false,
                'error',
                'queue'
            );
            return null;
        }

        $this->cleanupExpired(100);

        $now = time();
        $ttl = max(1, $ttl);
        $eventId = isset($payload['eventId']) ? (string) $payload['eventId'] : '';
        if ($eventId === '') {
            $eventId = bin2hex(random_bytes(16));
        }

        $sql = "INSERT INTO {$this->table}
            (`branch_hash`, `event_id`, `payload`, `created_at`, `expires_at`)
            VALUES (:branch_hash, :event_id, :payload, :created_at, :expires_at)
            ON DUPLICATE KEY UPDATE `id` = LAST_INSERT_ID(`id`)";
        $stmt = $this->modx->prepare($sql);
        if (!$stmt || !$stmt->execute([
            ':branch_hash' => $this->hashBranch($branch),
            ':event_id' => $eventId,
            ':payload' => $encoded,
            ':created_at' => $now,
            ':expires_at' => $now + $ttl,
        ])) {
            $this->logging->write(__METHOD__, 'Could not store event', [], false, 'error', 'queue');
            return null;
        }

        return (int) $this->modx->lastInsertId();
    }

    /**
     * @return array<int,array{cursor:int,eventId:string,data:array}>
     */
    public function readAfter(string $branch, int $cursor, int $limit = 100): array
    {
        if ($branch === '') {
            return [];
        }

        $limit = max(1, min(1000, $limit));
        $sql = "SELECT `id`, `event_id`, `payload`
            FROM {$this->table}
            WHERE `branch_hash` = :branch_hash
              AND `id` > :cursor
              AND `expires_at` >= :now
            ORDER BY `id` ASC
            LIMIT {$limit}";
        $stmt = $this->modx->prepare($sql);
        if (!$stmt || !$stmt->execute([
            ':branch_hash' => $this->hashBranch($branch),
            ':cursor' => max(0, $cursor),
            ':now' => time(),
        ])) {
            $this->logging->write(__METHOD__, 'Could not read events', [], false, 'error', 'queue');
            return [];
        }

        $events = [];
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $payload = json_decode((string) $row['payload'], true);
            if (!is_array($payload)) {
                $this->logging->write(
                    __METHOD__,
                    'Could not decode stored event',
                    ['cursor' => (int) $row['id']],
                    false,
                    'warning',
                    'queue'
                );
                continue;
            }
            $events[] = [
                'cursor' => (int) $row['id'],
                'eventId' => (string) $row['event_id'],
                'data' => $payload,
            ];
        }
        $stmt->closeCursor();

        return $events;
    }

    /**
     * The last cursor of the branch: a new tab starts reading after it.
     */
    public function headCursor(string $branch): int
    {
        if ($branch === '') {
            return 0;
        }

        $sql = "SELECT MAX(`id`) FROM {$this->table} WHERE `branch_hash` = :branch_hash";
        $stmt = $this->modx->prepare($sql);
        if (!$stmt || !$stmt->execute([':branch_hash' => $this->hashBranch($branch)])) {
            return 0;
        }
        $head = (int) $stmt->fetchColumn();
        $stmt->closeCursor();

        return $head;
    }

    /**
     * A cursor is accepted only when it belongs to the current branch. This
     * prevents a stale sessionStorage cursor from acknowledging/skipping events
     * after PHP session regeneration or a custom branch switch.
     */
    public function normalizeCursor(string $branch, int $cursor): int
    {
        if ($branch === '' || $cursor <= 0) {
            return 0;
        }

        $sql = "SELECT `id` FROM {$this->table}
            WHERE `branch_hash` = :branch_hash AND `id` = :cursor LIMIT 1";
        $stmt = $this->modx->prepare($sql);
        if (!$stmt || !$stmt->execute([
            ':branch_hash' => $this->hashBranch($branch),
            ':cursor' => $cursor,
        ])) {
            return 0;
        }
        $valid = (int) $stmt->fetchColumn();
        $stmt->closeCursor();

        return $valid === $cursor ? $cursor : 0;
    }

    /**
     * Opportunistic bounded cleanup; safe to call at the start of a request.
     */
    public function cleanupExpired(int $limit = 500): int
    {
        $limit = max(1, min(5000, $limit));
        $sql = "DELETE FROM {$this->table} WHERE `expires_at` < :now LIMIT {$limit}";
        $stmt = $this->modx->prepare($sql);
        if (!$stmt || !$stmt->execute([':now' => time()])) {
            $this->logging->write(__METHOD__, 'Could not clean expired events', [], false, 'warning', 'queue');
            return 0;
        }

        return $stmt->rowCount();
    }

    /** Забывает события посетителя (выход из учётной записи). */
    public function clearBranch(string $branch): void
    {
        $stmt = $branch === '' ? false : $this->modx->prepare("DELETE FROM {$this->table} WHERE `branch_hash` = ?");
        $stmt && $stmt->execute([$this->hashBranch($branch)]);
    }

    private function hashBranch(string $branch): string
    {
        return hash('sha256', $branch);
    }
}
