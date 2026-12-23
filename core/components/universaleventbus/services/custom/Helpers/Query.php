<?php

namespace UniversalEventBus\Helpers;

/** Выполнение запросов xPDO с привязкой параметров и явным списком колонок. */
class Query
{
    /** @var object modX */
    private $modx;

    public function __construct($modx)
    {
        $this->modx = $modx;
    }

    /**
     * Добавляет в запрос только те колонки списка, что есть в модели и не служебные.
     */
    public function select($query, string $class, string $alias, array $columns, string $prefix = ''): void
    {
        $known = array_keys($this->modx->getFields($class) ?: []);
        $columns = array_values(array_filter(
            array_unique(array_intersect($columns, $known)),
            static function ($column) {
                return !FieldPolicy::isService($column);
            }
        ));
        if ($columns) {
            $query->select($this->modx->getSelectColumns($class, $alias, $prefix, $columns));
        }
    }

    /** Все колонки модели, кроме служебных. */
    public function selectAll($query, string $class, string $alias, string $prefix = ''): void
    {
        $this->select($query, $class, $alias, array_keys($this->modx->getFields($class) ?: []), $prefix);
    }

    /**
     * @param \xPDOQuery|string $query
     * @return mixed строка результата, все строки или пустой массив
     */
    public function run($query, string $method = 'fetch', int $fetchType = \PDO::FETCH_ASSOC)
    {
        if (!in_array($method, ['fetch', 'fetchAll', 'fetchColumn'], true)) {
            return [];
        }
        $start = microtime(true);
        if (is_string($query)) {
            $stmt = $this->modx->prepare($query);
        } else {
            $query->prepare();
            $stmt = $query->stmt;
        }
        if (!$stmt || !$stmt->execute()) {
            return [];
        }
        $this->modx->queryTime += microtime(true) - $start;
        $this->modx->executedQueries++;

        return ($method === 'fetchColumn' ? $stmt->fetchColumn() : $stmt->$method($fetchType)) ?: [];
    }
}
