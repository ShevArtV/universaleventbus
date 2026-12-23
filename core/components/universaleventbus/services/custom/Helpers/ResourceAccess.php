<?php

namespace UniversalEventBus\Helpers;

/**
 * Какие ресурсы можно показать текущему посетителю: опубликованные, не удалённые, из
 * контекстов витрины и доступные ему по группам ресурсов — как при открытии страницы.
 */
class ResourceAccess
{
    /** @var object modX */
    private $modx;

    private Query $query;

    /** @var array<int,bool> */
    private array $checked = [];

    public function __construct($modx, Query $query)
    {
        $this->modx = $modx;
        $this->query = $query;
    }

    public function isVisible(int $id): bool
    {
        return $id > 0 && $this->visible([$id]) !== [];
    }

    /** @param int[] $ids */
    public function visible(array $ids): array
    {
        $new = array_values(array_diff($ids, array_keys($this->checked)));
        if ($new) {
            $this->checked += array_fill_keys($new, false);
            $q = $this->modx->newQuery('modResource');
            $q->select($this->modx->getSelectColumns('modResource', 'modResource', '', ['id']));
            $q->where(['id:IN' => $new, 'published' => 1, 'deleted' => 0, 'context_key:!=' => 'mgr']);
            $open = array_map('intval', $this->query->run($q, 'fetchAll', \PDO::FETCH_COLUMN));
            $grouped = $open ? $this->grouped($open) : [];
            foreach ($open as $id) {
                $this->checked[$id] = !isset($grouped[$id]) || $this->isAllowed($id);
            }
        }
        return array_values(array_filter($ids, function ($id) {
            return $this->checked[$id] ?? false;
        }));
    }

    /** Ресурсы, привязанные к группам: только им нужна проверка прав. */
    private function grouped(array $ids): array
    {
        $q = $this->modx->newQuery('modResourceGroupResource');
        $q->select($this->modx->getSelectColumns('modResourceGroupResource', 'modResourceGroupResource', '', ['document']));
        $q->where(['document:IN' => $ids]);
        return array_flip(array_map('intval', $this->query->run($q, 'fetchAll', \PDO::FETCH_COLUMN)));
    }

    private function isAllowed(int $id): bool
    {
        $resource = $this->modx->getObject('modResource', $id);
        return $resource && $resource->checkPolicy('load') && $resource->checkPolicy('view');
    }
}
