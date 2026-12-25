<?php

// Объявления классов сайта и других пакетов — только для статического анализа.

const MODX_LOG_LEVEL_ERROR = 1;
const MODX_LOG_LEVEL_INFO = 3;

class miniShop2
{
    /** @var msCartHandler */
    public $cart;
    /** @var msOrderHandler */
    public $order;

    /** @return bool */
    public function initialize($ctx = 'web', $scriptProperties = []) {}
}

class msCartHandler
{
    /** @return array */
    public function get() {}

    /** @return array|string */
    public function status($data = []) {}
}

class msOrderHandler
{
    /** @return array */
    public function get() {}

    /** @return array|string */
    public function getCost($with_cart = true, $only_cost = false) {}
}

class msOrder extends xPDOSimpleObject
{
}

class msoptionsprice
{
    /** @return float|int|string */
    public function getCostByModification($rid = 0, $price = 0, $modification = null, ...$args) {}

    /** @return array|false */
    public function getModificationByOptions($rid = 0, $options = [], $strict = null, ...$args) {}
}

class mxLogger
{
    /** @return mixed */
    public function log(...$args) {}
}

class xPDOGenerator_my extends xPDOGenerator_mysql
{
}
