<?php

namespace UniversalEventBus\Helpers;

/** Данные посетителя для события. */
class Buyer
{
    /** Поля адреса заказа, которые к покупателю не относятся. */
    private const NOT_CONTACTS = ['id', 'order_id', 'user_id', 'createdon', 'updatedon', 'properties'];

    /** @var object modX */
    private $modx;

    private Query $query;

    public function __construct($modx, Query $query)
    {
        $this->modx = $modx;
        $this->query = $query;
    }

    public function request(): array
    {
        return [
            'ip' => ClientIp::detect($this->modx) ?: (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            'userAgent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'referrer' => $_SERVER['HTTP_REFERER'] ?? '',
            'id' => PayloadEncoder::visitorId($this->modx, (string) session_id()),
        ];
    }

    /** Вошедший пользователь витрины; 0 — гость. */
    public function currentUserId(string $ctx): int
    {
        $user = $this->modx->user;
        if (!$user || (int) $user->get('id') <= 0) {
            return 0;
        }
        foreach (array_unique([$ctx, (string) $this->modx->context->get('key')]) as $key) {
            if ($user->isAuthenticated($key)) {
                return (int) $user->get('id');
            }
        }
        return 0;
    }

    public function profile(int $userId, FieldPolicy $fields): array
    {
        $extra = $fields->extra('userData');
        $q = $this->modx->newQuery('modUser');
        $q->leftJoin('modUserProfile', 'Profile');
        $this->query->select($q, 'modUserProfile', 'Profile', array_merge(FieldPolicy::PROFILE_FIELDS, $extra));
        if (in_array('username', $extra, true)) {
            $this->query->select($q, 'modUser', 'modUser', ['username']);
        }
        $q->where(['modUser.id' => $userId]);
        return $this->query->run($q);
    }

    /** Контакты, указанные в самом заказе. */
    public function contacts(array $order): array
    {
        $contacts = [];
        foreach ($order as $key => $value) {
            if (strpos($key, 'address_') !== 0) {
                continue;
            }
            $key = substr($key, strlen('address_'));
            if (!in_array($key, self::NOT_CONTACTS, true)) {
                $contacts[$key] = $value;
            }
        }
        return $contacts;
    }
}
