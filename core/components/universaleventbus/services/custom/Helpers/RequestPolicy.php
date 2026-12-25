<?php

namespace UniversalEventBus\Helpers;

/**
 * Что принимается от браузера: ключи запроса, имя события, размер, частота, контекст.
 */
class RequestPolicy
{
    /** Остальное EventBus из запроса не читает: ветку, заказ и режим чтения задаёт только код сервера. */
    private const KEYS = ['eventName', 'uebTabKey', 'rid', 'uri', 'key'];

    /** @var object modX */
    private $modx;

    public function __construct($modx)
    {
        $this->modx = $modx;
    }

    /** @return int HTTP-код отказа или 0 */
    public function reject(array $post, int $contentLength): int
    {
        $maxBytes = (int) $this->modx->getOption('ueb_action_max_bytes', null, 65536);
        if ($maxBytes > 0 && $contentLength > $maxBytes) {
            return 413;
        }
        if (!$this->isEventAllowed($post['eventName'] ?? null)) {
            return 400;
        }
        $counter = new RateLimiter($this->modx);
        $bySession = (int) $this->modx->getOption('ueb_action_limit_session', null, 300);
        $byIp = (int) $this->modx->getOption('ueb_action_limit_ip', null, 1500);
        // Адрес не определён — он был бы общим для всех посетителей прокси; остаётся предел на сеанс.
        $ip = ClientIp::detect($this->modx);
        if (($ip !== '' && !$counter->hit('ip|' . $ip, $byIp))
            || !$counter->hit('session|' . session_id(), $bySession)
        ) {
            return 429;
        }
        return 0;
    }

    /** @param mixed $name */
    public function isEventAllowed($name): bool
    {
        if (!is_string($name) || !preg_match('/^[A-Za-z][A-Za-z0-9_.:-]{0,63}$/D', $name)) {
            return false;
        }
        $allowed = preg_split('/[\s,]+/', (string) $this->modx->getOption('ueb_allowed_events', null, ''), -1, PREG_SPLIT_NO_EMPTY);
        return !$allowed || in_array($name, $allowed, true);
    }

    public function properties(array $post): array
    {
        $result = array_filter(array_intersect_key($post, array_flip(self::KEYS)), 'is_scalar');
        if (isset($result['rid'])) {
            $result['rid'] = (int) $result['rid'];
        }
        return $result;
    }

    /** Первый существующий контекст витрины из присланных; иначе текущий. */
    public function context(array $candidates, string $current): string
    {
        foreach ($candidates as $key) {
            if (!is_string($key) || $key === '' || $key === 'mgr') {
                continue;
            }
            if ($key === $current || $this->modx->getCount('modContext', ['key' => $key])) {
                return $key;
            }
        }
        return $current;
    }

    /** Список id из запроса: целые, без повторов, не больше ueb_max_products. */
    public function ids($value): array
    {
        $ids = is_string($value) ? array_map('intval', explode(',', $value)) : [];
        $ids = array_values(array_unique(array_filter($ids, static function ($id) {
            return $id > 0;
        })));
        return array_slice($ids, 0, max(1, (int) $this->modx->getOption('ueb_max_products', null, 100)));
    }
}
