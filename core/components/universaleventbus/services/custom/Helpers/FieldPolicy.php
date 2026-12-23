<?php

namespace UniversalEventBus\Helpers;

/**
 * Состав данных события: что собирается на сервере и что уходит в браузер.
 *
 * Плагины на OnUebHandleEvent получают серверный набор целиком; список отсюда
 * применяется к событию последним, перед самой публикацией. Сайт добавляет своё поле
 * настройкой ueb_public_fields — «раздел.поле» через запятую:
 * pageData.introtext, orderData.comment, productsData.item_group_id, myKey.
 * Служебные поля (SERVICE_FIELDS) не публикуются и через настройку.
 */
class FieldPolicy
{
    /** Не публикуются никогда; профиль и способы оплаты читаются без них и на сервере. */
    public const SERVICE_FIELDS = [
        'sessionid', 'session_id', 'phpsessid', 'extended', 'failedlogincount', 'logincount', 'lastlogin',
        'thislogin', 'blocked', 'blockeduntil', 'blockedafter', 'internalkey', 'password', 'cachepwd', 'salt',
        'hash_class', 'remote_key', 'remote_data', 'sudo', 'payment_key',
    ];

    /** Поля профиля вошедшего покупателя. */
    public const PROFILE_FIELDS = [
        'fullname', 'email', 'phone', 'mobilephone', 'gender', 'dob', 'country', 'state', 'city', 'zip',
    ];

    public const RESOURCE_FIELDS = [
        'id', 'pagetitle', 'longtitle', 'menutitle', 'alias', 'uri', 'parent', 'template', 'class_key',
        'context_key', 'menuindex', 'published', 'deleted', 'publishedon',
    ];

    public const PRODUCT_FIELDS = [
        'price', 'old_price', 'article', 'weight', 'image', 'thumb', 'vendor', 'made_in', 'new',
        'popular', 'favorite', 'tags', 'color', 'size', 'options',
    ];

    public const VENDOR_FIELDS = ['id', 'name', 'country', 'logo'];

    private const ENVELOPE = ['eventName', 'eventTime', 'eventId', 'pageId', 'tabKey', 'pushed'];

    private const CART_LINE = [
        'id', 'key', 'product_id', 'name', 'price', 'old_price', 'discount_price', 'discount_cost', 'cost',
        'weight', 'count', 'count_change', 'count_diff', 'options', 'ctx',
    ];

    private const CART_STATUS = [
        'total_count', 'total_cost', 'total_weight', 'total_discount', 'total_positions',
    ];

    private const VARIANT = [
        'id', 'rid', 'name', 'label', 'price', 'old_price', 'article', 'weight', 'image', 'color', 'size', 'options',
    ];

    private const USER = [
        'id', 'ip', 'userAgent', 'referrer', 'fullname', 'receiver', 'email', 'phone', 'mobilephone',
        'country', 'region', 'state', 'city', 'index', 'zip',
    ];

    private const PRODUCT = [
        'id', 'name', 'price', 'quantity', 'weight', 'cost', 'url', 'brand', 'category', 'options', 'variant',
        'position', 'list', 'count_diff',
    ];

    private const ORDER = [
        'id', 'num', 'cost', 'cart_cost', 'delivery_cost', 'weight', 'status', 'status_id', 'payment', 'payment_id',
        'payment_name', 'payment_price', 'delivery', 'delivery_id', 'delivery_name', 'delivery_price', 'context',
        'createdon', 'updatedon', 'receiver', 'first_name', 'last_name', 'email', 'phone', 'country', 'region',
        'state', 'city', 'index', 'zip', 'address_receiver', 'address_first_name', 'address_last_name',
        'address_email', 'address_phone', 'address_country', 'address_region', 'address_city', 'address_index',
    ];

    /** @var array<string,string[]> */
    private array $extra = [];

    public function __construct(string $setting = '')
    {
        foreach (preg_split('/[\s,]+/', $setting, -1, PREG_SPLIT_NO_EMPTY) as $path) {
            $parts = explode('.', $path);
            $field = array_pop($parts);
            if ($field === '' || self::isService($field)) {
                continue;
            }
            $this->extra[$parts[0] ?? ''][] = $field;
        }
    }

    public static function isService(string $field): bool
    {
        // Префикс соединения таблиц (address_, delivery_…) служебное поле не маскирует.
        $field = strtolower($field);
        return in_array($field, self::SERVICE_FIELDS, true)
            || in_array(preg_replace('/^(address|delivery|payment|user|profile|vendor)_/', '', $field), self::SERVICE_FIELDS, true);
    }

    /** @return string[] */
    public function extra(string $section): array
    {
        return $this->extra[$section] ?? [];
    }

    /** Данные события, которые можно отдать в браузер. */
    public function publicEvent(array $event): array
    {
        $result = self::envelope($event) + $this->only($event, $this->extra(''));

        $result['userData'] = $this->section($event, 'userData', self::USER);
        $result['orderData'] = $this->section($event, 'orderData', self::ORDER);
        $page = array_merge(self::RESOURCE_FIELDS, self::PRODUCT_FIELDS, [
            'url', 'category', 'modification', 'variant', 'vendor_name', 'vendor_country', 'vendor_logo',
        ]);
        $result['pageData'] = $this->withVariant($this->section($event, 'pageData', $page));

        $line = array_merge(self::CART_LINE, $this->extra('cartData'));
        $cart = is_array($event['cartData'] ?? null) ? $event['cartData'] : [];
        $result['cartData'] = $cart === [] ? [] : [
            'products' => $this->each($cart['products'] ?? [], $line),
            'status' => $this->only((array) ($cart['status'] ?? []), array_merge(self::CART_STATUS, $this->extra('cartData'))),
            'item' => $this->only((array) ($cart['item'] ?? []), $line),
        ];

        $result['productsData'] = array_map(
            [$this, 'withVariant'],
            $this->each($event['productsData'] ?? [], array_merge(self::PRODUCT, $this->extra('productsData')))
        );

        return self::withoutService($result);
    }

    /** Убирает служебные поля на любой глубине; содержимое pushed собирает потребитель, его ключи не трогаем. */
    public static function withoutService(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($key === 'pushed') {
                continue;
            }
            if (is_string($key) && self::isService($key)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = self::withoutService($value);
            }
        }
        return $data;
    }

    private function section(array $event, string $name, array $fields): array
    {
        $data = is_array($event[$name] ?? null) ? $event[$name] : [];
        return $this->only($data, array_merge($fields, $this->extra($name)));
    }

    private function withVariant(array $data): array
    {
        if (is_array($data['variant'] ?? null)) {
            $data['variant'] = $this->only($data['variant'], array_merge(self::VARIANT, $this->extra('variant')));
        }
        return $data;
    }

    private function each($rows, array $fields): array
    {
        $result = [];
        foreach (is_array($rows) ? $rows : [] as $key => $row) {
            if (is_array($row)) {
                $result[$key] = $this->only($row, $fields);
            }
        }
        return $result;
    }

    /** Обязательная часть события: по ней браузер его узнаёт, в pushed — данные потребителей. */
    public static function envelope(array $event): array
    {
        return array_intersect_key($event, array_flip(self::ENVELOPE));
    }

    private function only(array $data, array $fields): array
    {
        return array_intersect_key($data, array_flip($fields));
    }
}
