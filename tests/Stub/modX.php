<?php

class xPDO
{
    public const OPT_CACHE_KEY = 'cache_key';
}

/** Настройки, чанки и запросы без базы. */
class modX
{
    public const LOG_LEVEL_ERROR = 1;
    public const LOG_LEVEL_WARN = 2;
    public const LOG_LEVEL_INFO = 3;
    /** @var array[] с чем вызван разбор тегов */
    public $parsed = [];
    /** @var array */
    public $options;
    /** @var string[] */
    public $chunks = [];
    /** @var array[] параметры выполненных запросов */
    public $queries = [];
    /** @var int что вернёт счётчик */
    public $hits = 1;
    /** @var object */
    public $lexicon;
    /** @var string[] */
    public $topics = [];

    public function __construct(array $options = [])
    {
        $this->options = $options;
        $this->lexicon = new class ($this) {
            private $modx;

            public function __construct(modX $modx)
            {
                $this->modx = $modx;
            }

            public function load($topic)
            {
                $this->modx->topics[] = $topic;
            }
        };
    }

    public function getOption($key, $options = null, $default = null)
    {
        return $this->options[$key] ?? $default;
    }

    public function lexicon($key)
    {
        return $key;
    }

    public function getChunk($name, array $properties = [])
    {
        return str_replace('[[+text]]', $properties['text'], $this->chunks[$name] ?? '');
    }

    public function getParser()
    {
        return new class ($this) {
            private $modx;

            public function __construct(modX $modx)
            {
                $this->modx = $modx;
            }

            public function processElementTags($parent, &$content, $cacheable, $remove, $prefix, $suffix, $tokens, $depth)
            {
                $this->modx->parsed[] = [$cacheable, $remove, $depth];
                $content = preg_replace('/\[\[.*?\]\]/', '', $content);

                return 1;
            }
        };
    }

    public function prepare($sql)
    {
        return new class ($this, $sql) extends PDOStatement {
            private $modx;
            private $sql;

            public function __construct(modX $modx, string $sql)
            {
                $this->modx = $modx;
                $this->sql = $sql;
            }

            public function execute(?array $params = null): bool
            {
                $this->modx->queries[] = [$this->sql, $params];

                return true;
            }

            #[ReturnTypeWillChange]
            public function fetchColumn(int $column = 0)
            {
                return $this->modx->hits;
            }
        };
    }
}
