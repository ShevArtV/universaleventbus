<?php

/** База сайта в памяти: ровно то, что нужно резолверам пакета. */
class xPDOTransport
{
    public const PACKAGE_ACTION = 'package_action';
    public const ACTION_INSTALL = 0;
    public const ACTION_UPGRADE = 1;
    public const ACTION_UNINSTALL = 2;
    public const PREEXISTING_MODE = 'preexisting_mode';
    public const PRESERVE_PREEXISTING = 0;
    public const RESTORE_PREEXISTING = 2;
    public $vehicles = [];
    public $xpdo;
    public $signature = 'universaleventbus-1.5.2-pl';

    public function __construct($xpdo)
    {
        $this->xpdo = $xpdo;
    }
}

class PackageRow
{
    public $class;
    public $data;
    private $modx;

    public function __construct(PackageModx $modx, string $class, array $data = [])
    {
        list($this->modx, $this->class, $this->data) = [$modx, $class, $data];
    }

    public function get($key)
    {
        return $this->data[$key] ?? null;
    }

    public function set($key, $value)
    {
        $this->data[$key] = $value;
    }

    public function fromArray(array $data)
    {
        $this->data = $data + $this->data;
    }

    public function save()
    {
        if (!in_array($this, $this->modx->rows, true)) {
            $this->data += ['id' => 100 + count($this->modx->rows)];
            $this->modx->rows[] = $this;
        }

        return $this->modx->saves;
    }
}

class PackageModx extends modX
{
    /** @var PackageRow[] */
    public $rows = [];
    public $saves = true;
    public $map = [];
    /** @var array<string, array{columns: string[], indexes: string[]}> */
    public $tables = [];
    /** @var bool у пользователя базы нет ALTER */
    public $readOnly = false;
    /** @var string[] */
    public $log = [];
    /** @var string[] */
    public $executed = [];
    /** @var int сколько строк меняет UPDATE */
    public $affected = 1;

    public function add(string $class, array $data): PackageRow
    {
        return $this->rows[] = new PackageRow($this, $class, $data);
    }

    public function find(string $class, array $where = []): array
    {
        return array_values(array_filter($this->rows, static function (PackageRow $row) use ($class, $where) {
            foreach ($where as $key => $value) {
                if (substr($key, -2) === ':>' ? $row->get(substr($key, 0, -2)) <= $value : $row->get($key) != $value) {
                    return false;
                }
            }

            return $row->class === $class;
        }));
    }

    public function getObject($class, $where)
    {
        return $this->find($class, $where)[0] ?? null;
    }

    public function getCount($class, $where)
    {
        return count($this->find($class, $where));
    }

    public function getIterator($class, $where = [])
    {
        return $this->find($class, $where);
    }

    public function newObject($class)
    {
        return new PackageRow($this, $class);
    }

    public function setOption($key, $value)
    {
        $this->options[$key] = $value;
    }

    public function log($level, $message)
    {
        $this->log[] = $level . ' ' . $message;
    }

    public function getTableName($class)
    {
        return '`' . $class . '`';
    }

    public function exec($sql)
    {
        $this->executed[] = $sql;

        return $this->affected;
    }

    public function errorInfo()
    {
        return [];
    }

    public function getCacheManager()
    {
        return new class {
            public function flushPermissions()
            {
            }
        };
    }

    public function addPackage($name, $path)
    {
    }

    public function loadClass($class)
    {
        // класс уже загружен прежней версией — карту в памяти xPDO не перечитывает
        $this->map += [$class => ['fields' => [], 'indexes' => []]];
    }

    public function getFields($class)
    {
        return $this->map[$class]['fields'];
    }

    public function getIndexMeta($class)
    {
        return $this->map[$class]['indexes'] + ['PRIMARY' => ['columns' => ['id' => []]]];
    }

    public function getManager()
    {
        return new class ($this) {
            private $modx;

            public function __construct(PackageModx $modx)
            {
                $this->modx = $modx;
            }

            public function createObjectContainer($class)
            {
                $this->modx->tables[$class] = ['columns' => [], 'indexes' => []];
                foreach (array_keys($this->modx->getFields($class)) as $field) {
                    $this->addField($class, $field);
                }
                foreach (array_keys($this->modx->getIndexMeta($class)) as $index) {
                    $this->addIndex($class, $index);
                }
            }

            public function addField($class, $field)
            {
                $this->change($class, 'columns', $field);
            }

            public function addIndex($class, $index)
            {
                return $this->change($class, 'indexes', $index);
            }

            private function change($class, $what, $name)
            {
                if (!$this->modx->readOnly) {
                    $this->modx->tables[$class][$what][] = $name;
                }

                return !$this->modx->readOnly;
            }

            public function alterField($class, $field)
            {
            }

            public function removeField($class, $field)
            {
            }

            public function removeIndex($class, $index)
            {
                return false;
            }
        };
    }

    public function query($sql)
    {
        return $this->prepare($sql);
    }

    public function prepare($sql)
    {
        if (!preg_match('/^SHOW (TABLES LIKE|COLUMNS|INDEX)\W+(?:(?:IN|FROM)\W+)?(\w+)/', $sql, $m)) {
            return parent::prepare($sql);
        }
        $table = $this->tables[$m[2]] ?? null;
        $rows = [
            'TABLES LIKE' => $table ? [[$m[2]]] : [],
            'COLUMNS' => array_map(static fn ($name) => ['Field' => $name], $table['columns'] ?? []),
            'INDEX' => array_map(static fn ($name) => ['Key_name' => $name, 'Column_name' => $name], $table['indexes'] ?? []),
        ][$m[1]];

        return new class ($rows) {
            private $rows;

            public function __construct(array $rows)
            {
                $this->rows = $rows;
            }

            public function execute()
            {
                return true;
            }

            public function fetchAll()
            {
                return $this->rows;
            }

            public function fetch()
            {
                return array_shift($this->rows) ?? false;
            }
        };
    }
}
