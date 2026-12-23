<?php

namespace UniversalEventBus\Helpers;

/** Данные заказа и его состав из miniShop2. */
class OrderReader
{
    /** @var object modX */
    private $modx;

    private Query $query;

    public function __construct($modx, Query $query)
    {
        $this->modx = $modx;
        $this->query = $query;
    }

    /** Заказ с адресом; о доставке и оплате — название и цена, без настроек способа. */
    public function order(int $orderId, FieldPolicy $fields): array
    {
        $q = $this->modx->newQuery('msOrder');
        $q->leftJoin('msOrderAddress', 'Address');
        $q->leftJoin('msDelivery', 'Delivery', 'Delivery.id = msOrder.delivery');
        $q->leftJoin('msPayment', 'Payment', 'Payment.id = msOrder.payment');
        $this->query->selectAll($q, 'msOrder', 'msOrder');
        $this->query->selectAll($q, 'msOrderAddress', 'Address', 'address_');
        foreach (['msDelivery' => 'Delivery', 'msPayment' => 'Payment'] as $class => $alias) {
            $prefix = strtolower($alias) . '_';
            $columns = ['id', 'name', 'price'];
            foreach ($fields->extra('orderData') as $field) {
                if (strpos($field, $prefix) === 0) {
                    $columns[] = substr($field, strlen($prefix));
                }
            }
            $this->query->select($q, $class, $alias, $columns, $prefix);
        }
        $q->where(['msOrder.id' => $orderId]);

        $order = $this->query->run($q);
        foreach ($order as $key => $value) {
            if (strpos($key, 'properties') !== false && !is_array($value)) {
                $order[$key] = json_decode((string) $value, true);
            }
        }
        return $order;
    }

    public function products(int $orderId): array
    {
        $q = $this->modx->newQuery('msOrderProduct');
        $q->select($this->modx->getSelectColumns('msOrderProduct', 'msOrderProduct'));
        $q->where(['msOrderProduct.order_id' => $orderId]);
        $products = $this->query->run($q, 'fetchAll');
        foreach ($products as $key => $product) {
            unset($product['id']);
            $product['options'] = json_decode((string) $product['options'], true);
            $products[$key] = $product;
        }
        return $products;
    }
}
