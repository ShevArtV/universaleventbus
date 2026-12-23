<?php

namespace UniversalEventBus\Helpers;

/**
 * Принадлежность заказа текущему посетителю (miniShop2).
 *
 * Id заказа из запроса подделывается: без проверки любой POST с msorder=N отдавал в шину
 * адрес, контакты и состав чужого заказа. Правила — как у canView в msGetOrder, только
 * анонимный user_id = 0 своим не считается.
 */
class OrderAccess
{
    /** @var \modX */
    private \modX $modx;

    public function __construct(\modX $modx)
    {
        $this->modx = $modx;
    }

    public function isOwned(int $orderId): bool
    {
        if ($orderId <= 0) {
            return false;
        }
        $sessionOrders = array_map('intval', (array)($_SESSION['minishop2']['orders'] ?? []));
        if (in_array($orderId, $sessionOrders, true)) {
            return true;
        }
        if ($this->canManage()) {
            return true;
        }
        $userId = $this->modx->user ? (int)$this->modx->user->get('id') : 0;
        if ($userId > 0 && $this->modx->getCount('msOrder', ['id' => $orderId, 'user_id' => $userId])) {
            return true;
        }

        $this->modx->log(\modX::LOG_LEVEL_WARN, sprintf(
            '[UniversalEventBus] foreign order rejected: id=%d, user=%d, ip=%s',
            $orderId,
            $userId,
            $_SERVER['REMOTE_ADDR'] ?? ''
        ));
        return false;
    }

    /** Менеджер с правом просматривать заказы. */
    public function canManage(): bool
    {
        $user = $this->modx->user;
        if (!$user || !$user->hasSessionContext('mgr')) {
            return false;
        }
        if ($user->get('sudo')) {
            return true;
        }
        $attributes = $user->getAttributes(['modAccessContext'], 'mgr');
        foreach ($attributes['modAccessContext']['mgr'] ?? [] as $access) {
            if (!empty($access['policy']['msorder_view'])) {
                return true;
            }
        }
        return false;
    }

    /** Заказ, только что оформленный в этой сессии: помним, кто его оформил. */
    public function remember(int $orderId): void
    {
        $_SESSION['ueb']['orderId'] = $orderId;
        $_SESSION['ueb']['orderUser'] = $this->userId();
    }

    /** Оформленный в сессии заказ, если посетитель с тех пор не сменился. */
    public function remembered(): int
    {
        $orderId = (int) ($_SESSION['ueb']['orderId'] ?? 0);
        if ($orderId <= 0) {
            return 0;
        }
        $owner = isset($_SESSION['ueb']['orderUser']) ? (int) $_SESSION['ueb']['orderUser'] : -1;
        // Гость мог войти в учётку сразу после оформления — заказ остаётся его.
        if ($owner === 0 || $owner === $this->userId() || $this->isOwned($orderId)) {
            return $orderId;
        }
        return 0;
    }

    public function forget(): void
    {
        unset($_SESSION['ueb']['orderId'], $_SESSION['ueb']['orderUser'], $_SESSION['ueb']['msorder']);
    }

    private function userId(): int
    {
        return $this->modx->user ? (int) $this->modx->user->get('id') : 0;
    }
}
