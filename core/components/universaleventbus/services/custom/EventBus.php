<?php

namespace UniversalEventBus;


use UniversalEventBus\Helpers\Logging;
use UniversalEventBus\Helpers\QueueManager;
use UniversalEventBus\Helpers\EventStore;
use UniversalEventBus\Helpers\Buyer;
use UniversalEventBus\Helpers\FieldPolicy;
use UniversalEventBus\Helpers\OrderAccess;
use UniversalEventBus\Helpers\OrderReader;
use UniversalEventBus\Helpers\PayloadEncoder;
use UniversalEventBus\Helpers\Query;
use UniversalEventBus\Helpers\RequestPolicy;
use UniversalEventBus\Helpers\ResourceAccess;
use Jaybizzle\CrawlerDetect\CrawlerDetect;

/**
 * @author Arthur Shevchenko (shev.art.v@yandex.ru)
 * @description Класс для передачи сервверных событий на фронт.
 */
class EventBus
{

    /**
     * @var \modX $modx
     */
    public \modX $modx;
    /**
     * @var Logging $logging
     */
    public Logging $logging;
    /**
     * @var QueueManager $queuemanager
     */
    public QueueManager $queuemanager;
    /**
     * @var EventStore $eventstore
     */
    public EventStore $eventstore;
    /**
     * @var \msoptionsprice|null $msop
     */
    protected ?\msoptionsprice $msop;
    /**
     * @var array|null $properties
     */
    private ?array $properties;
    /**
     * @var array $replacements
     */
    public array $replacements = [];
    /**
     * @var bool $isBot
     */
    public bool $isBot = false;
    /**
     * @var array $output
     */
    public array $output = [];
    /**
     * @var array|string[] $cacheOptions
     */
    private array $cacheOptions = [\xPDO::OPT_CACHE_KEY => 'eventbus'];
    /**
     * @var int $cacheExpireTime
     */
    private int $cacheExpireTime = 86400;
    /**
     * @var string $ctx
     */
    public string $ctx = 'web';
    /**
     * @var bool $debug
     */
    public bool $debug;
    /**
     * @var bool $useCache
     */
    private bool $useCache;
    /**
     * @var bool $dispatch
     */
    public bool $dispatch = true;
    /**
     * @var array $product
     */
    public array $product = [];
    /**
     * @var array $pageData
     */
    public array $pageData = [];
    /**
     * @var \miniShop2|null $miniShop2
     */
    public ?\miniShop2 $miniShop2 = null;
    /**
     * Id of the current page load: one per PHP request, shared by all instances.
     */
    private static string $pageId = '';
    /**
     * Stream position before this page published anything: a new tab starts here.
     */
    private static ?int $startCursor = null;
    /**
     * @var array $webConfig
     */
    public array $webConfig;
    /**
     * @var string $branch
     */
    public string $branch;
    /**
     * @var string $contextCookieName
     */
    public string $contextCookieName;
    /**
     * @var string $requestContextParam
     */
    private string $requestContextParam = 'ctx';

    /**
     * @var array $translit
     */
    private array $translit;
    /**
     * @var array $options
     */
    public array $options = [];
    /**
     * @var string $sessionId
     */
    public string $sessionId = '';

    private Query $query;

    private FieldPolicy $fields;

    private RequestPolicy $request;

    private OrderAccess $orderAccess;

    private ResourceAccess $resourceAccess;

    private Buyer $buyer;

    /**
     * @param \modX $modx
     * @param array|null $properties
     */
    public function __construct(\modX $modx, ?array $properties = [])
    {
        $this->modx = $modx;
        $this->properties = $properties;
        $this->initialize();
    }

    /**
     * @return void
     */
    private function initialize()
    {
        $this->branch = !empty($this->properties['branch']) ? (string) $this->properties['branch'] : session_id();
        $this->debug = $this->modx->getOption('ueb_debug', null, true);
        $this->useCache = $this->modx->getOption('ueb_cache', null, true);
        $this->contextCookieName = $this->modx->getOption('ueb_context_cookie_name', null, 'ueb_context');
        $translit = $this->modx->getOption('ueb_translit', null, '');
        $this->translit = $translit ? explode(',', $translit) : [];
        $this->logging = new Logging($this->modx, $this->debug, $this->modx->getOption('ueb_log_level', null, 'error'));
        $this->logging->setProcess('universaleventbus_' . substr(md5((string) $this->branch), 0, 12));
        $this->queuemanager = new QueueManager($this->modx);
        $this->eventstore = new EventStore($this->modx);
        $this->query = new Query($this->modx);
        $this->fields = new FieldPolicy((string) $this->modx->getOption('ueb_public_fields', null, ''));
        $this->request = new RequestPolicy($this->modx);
        $this->orderAccess = new OrderAccess($this->modx);
        $this->resourceAccess = new ResourceAccess($this->modx, $this->query);
        $this->buyer = new Buyer($this->modx, $this->query);

        // SSE/cursor endpoints need the branch hooks, but not crawler detection,
        // miniShop2 or msOptionsPrice initialization.
        $onReading = !empty($this->properties['onReading']);
        if ($onReading) {
            $this->notifyInit();
            return;
        }

        $crawlerDetect = new CrawlerDetect;
        $this->isBot = $crawlerDetect->isCrawler();
        $this->msop = $this->setMsOptionPrice();
        $this->miniShop2 = $this->modx->getService('miniShop2');

        $this->notifyInit();
    }

    /**
     * invokeEvent() подменяет modx->event событием OnUebInit. Плагину, который создал шину, нужно своё:
     * по нему он решает, подключать ли скрипт страницы и запоминать ли заказ.
     */
    private function notifyInit(): void
    {
        $event = $this->modx->event;
        $this->modx->invokeEvent('OnUebInit', [
            'branch' => $this->branch,
            'EventBus' => &$this
        ]);
        $this->modx->event = $event;
    }

    /**
     * @return object|null
     */
    private function setMsOptionPrice(): ?object
    {
        $corePath = $this->modx->getOption(
            'msoptionsprice_core_path',
            null,
            $this->modx->getOption('core_path', null, MODX_CORE_PATH) . 'components/msoptionsprice/'
        );

        $msoptionsprice = $this->modx->getService(
            'msoptionsprice',
            'msoptionsprice',
            $corePath . 'model/msoptionsprice/',
            array('core_path' => $corePath)
        );
        if (!$msoptionsprice) {
            return null;
        }
        $msoptionsprice->initialize($this->ctx, []);
        return $msoptionsprice;
    }

    /**
     * Кука контекста ставится на домен основного контекста, чтобы переключение
     * переживало переход между витринами: у мультидоменного сайта они часто
     * разведены по поддоменам одного домена.
     *
     * ⚠️ Домен берётся строкой: fetch(PDO::FETCH_COLUMN) возвращает значение
     * колонки, а не массив. Прежний `[0]` брал ПЕРВЫЙ СИМВОЛ этой строки, и
     * кука уходила на домен вида `s` — браузер её отбрасывал, а контекст
     * откатывался к дефолтному на каждом чужом поддомене.
     *
     * @return void
     */
    public function setContextCookie()
    {
        $expirationTime = time() + (30 * 24 * 60 * 60);
        $q = $this->modx->newQuery('modContextSetting');
        $q->select('value');
        $q->where(['key' => 'http_host', 'context_key' => 'web']);
        $host = $this->query->run($q, 'fetchColumn');
        if (!is_string($host) || $host === '') {
            $host = $_SERVER['HTTP_HOST'];
        }

        // Домен основного контекста не обслуживает текущий запрос (витрины на
        // разных доменах, а не поддоменах) — кука остаётся на своём домене.
        if (strpos($_SERVER['HTTP_HOST'], $host) === false) {
            $host = $this->modx->getOption('http_host');
        }

        setcookie($this->contextCookieName, $this->modx->context->key, [
            'expires' => $expirationTime,
            'path' => '/',
            'domain' => $host,
            'secure' => $this->isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
            || $this->modx->getOption('server_protocol', null, 'http') === 'https';
    }

    /**
     * Убирает из $modx->jscripts / $modx->loadedjscripts блоки UEB, пришедшие из кэша ресурса:
     * `window.uebConfig = ...` и тег модуля (адрес — по ueb_frontend_js без `?v=`).
     * Чужие скрипты не трогает.
     */
    protected function removeCachedScripts(string $indexJS): void
    {
        $configMarker = 'window.uebConfig =';
        $moduleBase = $indexJS !== '' ? explode('?', $indexJS, 2)[0] : '';
        $isOurs = static function ($src) use ($configMarker, $moduleBase) {
            if (!is_string($src)) {
                return false;
            }
            if (strpos($src, $configMarker) !== false) {
                return true;
            }
            return $moduleBase !== '' && strpos($src, '<script type="module" src="' . $moduleBase) !== false;
        };

        if (!empty($this->modx->jscripts) && is_array($this->modx->jscripts)) {
            $kept = array_filter($this->modx->jscripts, static function ($src) use ($isOurs) {
                return !$isOurs($src);
            });
            if (count($kept) !== count($this->modx->jscripts)) {
                // regClientScript пишет в jscripts[count()] — индексы должны быть последовательными
                $this->modx->jscripts = array_values($kept);
            }
        }
        if (!empty($this->modx->loadedjscripts) && is_array($this->modx->loadedjscripts)) {
            foreach (array_keys($this->modx->loadedjscripts) as $src) {
                if ($isOurs($src)) {
                    unset($this->modx->loadedjscripts[$src]);
                }
            }
        }
    }

    /**
     * @param int $templateId
     * @return void
     */
    public function loadJS(int $templateId)
    {
        $allowedTemplates = $this->modx->getOption('ueb_allowed_templates', null, '');
        $allowedTemplates = $allowedTemplates ? explode(',', $allowedTemplates) : [];
        if (!empty($allowedTemplates) && !in_array($templateId, $allowedTemplates)) {
            return;
        }

        $indexJS = $this->modx->getOption('ueb_frontend_js', null, '');
        $packageVersion = $this->getPackageVersion();
        $scriptsVersion = $packageVersion ? '?v=' . md5($packageVersion) : '';
        $openClasses = $this->modx->getOption('ueb_open_classes', null, '');
        $closeClasses = $this->modx->getOption('ueb_close_classes', null, '');
        //$scriptsVersion = '?v=' . time();

        $this->webConfig = [
            'version' => $scriptsVersion,
            'handlerPath' => $this->modx->getOption('ueb_sse_handler_path', null, '/assets/components/universaleventbus/php/ssehandler.php'),
            'actionUrl' => $this->modx->getOption('ueb_action_url', null, '/assets/components/universaleventbus/php/action.php'),
            'transport' => $this->modx->getOption('ueb_transport', null, 'adaptive'),
            'transportStart' => $this->modx->getOption('ueb_transport_start', null, 'immediate') === 'lazy' ? 'lazy' : 'immediate',
            'streamIdleTimeout' => (int) $this->modx->getOption('ueb_stream_idle_timeout', null, 30000),
            'cursorPollInitial' => (int) $this->modx->getOption('ueb_cursor_poll_initial', null, 2000),
            'cursorPollMax' => (int) $this->modx->getOption('ueb_cursor_poll_max', null, 30000),
            'navigationTimeout' => (int) $this->modx->getOption('ueb_navigation_timeout', null, 1200),
            'openClasses' => $openClasses ? explode(',', $openClasses) : [],
            'closeClasses' => $closeClasses ? explode(',', $closeClasses) : [],
            'ctx' => (string) $this->modx->context->get('key'),
            'pageId' => self::getPageId(),
            'startCursor' => $this->getStartCursor(),
        ];

        $this->modx->invokeEvent('OnGetUebWebConfig', [
            'webConfig' => $this->webConfig,
            'object' => $this
        ]);

        // Страница из кэша ресурса приносит с собой снимок блоков UEB (jscripts кэшируются) —
        // убираем его, чтобы остались только свежие конфиг (pageId, startCursor) и тег модуля.
        $this->removeCachedScripts((string) $indexJS);

        $webConfig = json_encode(
            $this->webConfig,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        if ($indexJS) {
            $indexJS .= $scriptsVersion;
            $this->modx->regClientScript(
                "<script> window.uebConfig = {$webConfig}; </script>",
                true
            );
            $this->modx->regClientScript('<script type="module" src="' . $indexJS . '"></script>', true);
        }
    }

    /**
     * @return string
     */
    private function getPackageVersion(): string
    {
        $q = $this->modx->newQuery('transport.modTransportPackage');
        $q->select('signature');
        $q->sortby('installed', 'DESC');
        $q->limit(1);
        $q->prepare();
        if (!$q->stmt->execute()) {
            return '';
        }
        return $q->stmt->fetchColumn();
    }

    private function getStartCursor(): int
    {
        if (self::$startCursor === null) {
            $legacy = $this->modx->getOption('ueb_transport', null, 'adaptive') === 'legacy';
            self::$startCursor = $legacy ? 0 : $this->eventstore->headCursor($this->branch);
        }
        return self::$startCursor;
    }

    /**
     * Key of the browser tab that sent the event from its page (UEB JS sendEvent).
     */
    private function getTabKey(): string
    {
        $tabKey = (string) ($this->properties['uebTabKey'] ?? '');
        return preg_match('/^[a-zA-Z0-9-]{8,64}$/', $tabKey) ? $tabKey : '';
    }

    public static function getPageId(): string
    {
        if (self::$pageId === '') {
            self::$pageId = bin2hex(random_bytes(8));
        }
        return self::$pageId;
    }

    /**
     * @param string $eventName
     * @return bool
     */
    public function handleEvent(string $eventName): bool
    {
        // Read before plugins below run: invokeEvent() rewrites modx->event.
        $isPageRender = ($this->modx->event->name ?? '') === 'OnLoadWebDocument';
        // На странице контекст уже верный. В остальных запросах его называет страница; кука — запасной
        // путь: она общая для поддоменов и хранит контекст последней открытой вкладки.
        $this->ctx = $this->request->context(
            $isPageRender ? [] : [$_REQUEST[$this->requestContextParam] ?? '', $_COOKIE[$this->contextCookieName] ?? ''],
            (string) $this->modx->context->get('key')
        );

        if ($this->miniShop2 && empty($this->miniShop2->initialized[$this->ctx])) {
            $this->miniShop2->initialize($this->ctx);
        }

        $this->modx->invokeEvent('OnBeforeUebHandleEvent', [
            'dispatch' => $this->dispatch,
            'EventBus' => &$this
        ]);

        if (($this->isBot && strpos($eventName,'OnChangeOrderStatus') === false) || !$this->dispatch) {
            return false;
        }

        $this->output = [
            'eventName' => $eventName,
            'eventTime' => time(),
            'eventId' => $this->getEventId($eventName),
            'userData' => [],
            'pageData' => $this->getPageData(),
            'orderData' => $this->getOrderData(),
            'cartData' => $this->getCartData($eventName),
            'productsData' => [],
            'pushed' => []
        ];
        // Page render events belong to the tab with this page, not to whichever tab leads the bus.
        if ($isPageRender) {
            $this->getStartCursor();
            $this->output['pageId'] = self::getPageId();
        }
        // Events sent from a page belong to the tab that sent them.
        $tabKey = $this->getTabKey();
        if ($tabKey !== '') {
            $this->output['tabKey'] = $tabKey;
        }
        $this->output['userData'] = $this->getUserData($this->getUserId());
        $this->output['productsData'] = $this->getProductsData($eventName);

        if (empty($this->output['productsData']) && ($this->output['pageData']['class_key'] ?? '') === 'msProduct') {
            $this->output['productsData'] = [];
        }

        $this->modx->invokeEvent('OnUebHandleEvent', [
            'options' => $this->options,
            'output' => $this->output,
            'EventBus' => &$this
        ]);

        if ($this->dispatch) {
            // Плагины выше получили событие целиком; в браузер уходят только публичные поля.
            $event = $this->fields->publicEvent($this->output);
            $secrets = [(string) ($this->output['orderData']['properties']['session_id'] ?? '')];
            $transport = $this->modx->getOption('ueb_transport', null, 'adaptive');
            if ($transport === 'legacy') {
                $encoded = PayloadEncoder::encode($this->modx, $event, array_merge($secrets, [$this->branch]));
                $this->dispatch = $encoded !== null
                    && $this->queuemanager->addToQueue($this->branch, $encoded, $this->options);
            } else {
                $ttl = isset($this->options['ttl'])
                    ? (int) $this->options['ttl']
                    : (int) $this->modx->getOption('ueb_event_ttl', null, 300);
                if ($this->eventstore->publish($this->branch, $event, $ttl, $secrets) === null) {
                    $this->dispatch = false;
                }
            }
        }
        return $this->dispatch;
    }

    /**
     * Чьи данные нужны событию: покупатель заказа, иначе вошедший пользователь.
     */
    private function getUserId(): int
    {
        if (!empty($this->output['orderData']['user_id'])) {
            return (int) $this->output['orderData']['user_id'];
        }
        return $this->buyer->currentUserId($this->ctx);
    }

    /**
     * @param string $eventName
     * @return string
     */
    public function getEventId(string $eventName): string
    {
        try {
            return bin2hex(random_bytes(16));
        } catch (\Throwable $exception) {
            return md5($eventName . microtime(true) . uniqid('', true));
        }
    }

    /**
     * Профиль отдаётся его владельцу и менеджеру заказов. Заказ, привязанный к чужой
     * учётной записи (гость указал её почту), даёт только контакты из самого заказа.
     *
     * @param int $userId
     * @return array
     */
    public function getUserData(int $userId): array
    {
        $userData = $this->buyer->request();
        if ($userId > 0
            && ($userId === $this->buyer->currentUserId($this->ctx) || $this->orderAccess->canManage())
        ) {
            $userData = array_merge($userData, $this->buyer->profile($userId, $this->fields));
        }
        $userData = array_merge($userData, array_filter(
            $this->buyer->contacts($this->output['orderData'] ?? [])
        ));

        return $this->filterArray($userData);
    }

    /**
     * @return array
     */
    public function getPageData(): array
    {
        if (!$where = $this->getConditionsForGetResourceData()) {
            $this->dispatch = false;
            return [];
        }

        $resourceData = $this->getResourceData($where);
        // Страница, открытая самим MODX, уже прошла его проверку доступа.
        $isRendered = $this->modx->resource && ($resourceData['id'] ?? 0) == $this->modx->resource->id
            && !isset($this->properties['rid']) && !isset($this->properties['uri']);
        if (!$isRendered && !$this->resourceAccess->isVisible((int) ($resourceData['id'] ?? 0))) {
            $resourceData = [];
        }

        $this->dispatch = isset($resourceData['id']);
        if ($this->msop && ($resourceData['class_key'] ?? '') === 'msProduct') {
            $resourceData['modification'] = (int) ($_REQUEST['mid'] ?? 0);
            $resourceData['options'] = $this->getRequestOptions();
            $resourceData['variant'] = $this->getProductVariant($resourceData);
            $resourceData['price'] = $this->getShowPrice($resourceData);
        }

        $this->pageData = $resourceData;
        $this->modx->invokeEvent('OnUebGetPageData', [
            'pageData' => $this->pageData,
            'EventBus' => &$this
        ]);

        return $this->filterArray($this->pageData);
    }

    private function getRequestOptions(): array
    {
        $options = $_REQUEST['options'] ?? [];
        if (is_string($options)) {
            $options = json_decode($options, true);
        }
        return is_array($options) ? $options : [];
    }

    /**
     * @return array
     */
    private function getConditionsForGetResourceData(): array
    {
        $extension = explode('?', $_SERVER['REQUEST_URI'] ?? '')[0];
        $extension = pathinfo($extension, PATHINFO_EXTENSION);

        if (isset($this->properties['rid'])) {
            return [
                'id' => (int) $this->properties['rid']
            ];
        } elseif (isset($this->properties['uri'])) {
            $uri = ltrim((string) $this->properties['uri'], '/');
            return [
                'uri' => $uri,
                'context_key' => $this->ctx
            ];
        } elseif ($this->modx->resource && in_array($extension, ['html', ''])) {
            return [
                'id' => $this->modx->resource->id
            ];
        } elseif ($extension === 'php') {
            $uri = ltrim((string) parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH), '/');
            if (!$uri) {
                return [
                    'id' => $this->modx->getContext($this->ctx)->getOption('site_start')
                ];
            }
            return [
                'uri' => $uri,
                'context_key' => $this->ctx
            ];
        }

        return [];
    }

    /**
     * @param array $where
     * @param string|null $fetchMethod
     * @return array
     */

    public function getResourceData(array $where, ?string $fetchMethod = 'fetch'): array
    {
        $columns = array_merge(FieldPolicy::RESOURCE_FIELDS, FieldPolicy::PRODUCT_FIELDS, $this->fields->extra('pageData'));
        $hash = md5(json_encode([$where, $fetchMethod, $this->ctx, $columns]));
        if ($this->useCache && $output = $this->modx->cacheManager->get($hash, $this->cacheOptions)) {
            return $output;
        }

        $q = $this->modx->newQuery('modResource');
        $this->query->select($q, 'modResource', 'modResource', $columns);
        $q->leftJoin('modResource', 'Category', 'modResource.parent = Category.id');
        $q->select('Category.pagetitle as category');
        if ($this->miniShop2 instanceof \miniShop2) {
            $q->leftJoin('msProductData', 'Data', 'modResource.id = Data.id');
            $this->query->select($q, 'msProductData', 'Data', array_diff($columns, ['id']));
            $q->leftJoin('msVendor', 'Vendor', 'Data.vendor = Vendor.id');
            $this->query->select($q, 'msVendor', 'Vendor', FieldPolicy::VENDOR_FIELDS, 'vendor_');
        }
        $q->where($where);
        if ($output = $this->execute($q, $fetchMethod)) {
            if ($fetchMethod === 'fetchAll') {
                foreach ($output as $k => $v) {
                    $output[$k]['url'] = $this->modx->makeUrl($v['id'], $this->ctx, '', 'full');
                }
            } else {
                $output['url'] = $this->modx->makeUrl($output['id'], $this->ctx, '', 'full');
            }

            // База не различает регистр и хвостовые пробелы адреса: кэш — только для точного.
            if (!isset($where['uri']) || $where['uri'] === ($output['uri'] ?? null)) {
                $this->modx->cacheManager->set($hash, $output, $this->cacheExpireTime, $this->cacheOptions);
            }
            if ($this->debug && $this->sessionId === session_id()) {
                $this->logging->write(__METHOD__ . ':' . __LINE__, 'resourceData: ', $output, false, 'debug', 'events');
            }
            return $output;
        }
        return [];
    }

    /**
     * @return array
     */
    public function getOrderData(): array
    {
        if (!($this->miniShop2 instanceof \miniShop2)) {
            return [];
        }
        $orderId = $this->getOrderId();
        if (!$orderId) {
            return $this->miniShop2->order->get() ?: [];
        }

        $orderData = (new OrderReader($this->modx, $this->query))->order($orderId, $this->fields);
        if ($this->debug && $this->sessionId === session_id()) {
            $this->logging->write(__METHOD__ . ':' . __LINE__, 'orderData: ', $orderData, false, 'debug', ['events', 'order']);
        }
        $orderData = $this->translitArray($orderData);
        return $this->filterArray($orderData);
    }

    /**
     * Изменение позиции считается сравнением актуальной корзины со снимком
     * предыдущего события.
     *
     * ⚠️ Позицию, удалённую целиком, в актуальной корзине уже нет: её поля
     * приходится брать из снимка. Прежний код на этом и сравнивал снимок сам с
     * собой — количество после удаления получалось равным количеству до него,
     * `count_diff` выходил нулём, а `count_change` пустым. Потребители видели
     * «ничего не изменилось» на полном удалении позиции.
     *
     * Сводка корзины `status` на событиях самой корзины (msOnAddToCart / msOnChangeInCart /
     * msOnRemoveFromCart) собирается только при ueb_cart_event_status = 1 (по умолчанию):
     * cart->status() заново гоняет всех подписчиков msOnGetStatusCart. Потребители
     * корзинных событий читают `products` и `item`, а не `status`.
     *
     * @param string $eventName имя обрабатываемого события
     * @return array
     */
    public function getCartData(string $eventName = ''): array
    {
        if (!($this->miniShop2 instanceof \miniShop2)) {
            return [];
        }
        $key = $this->properties['key'] ?? '';
        $cart = $this->miniShop2->cart->get();
        $snapshot = $_SESSION['ueb']['cart'][$key] ?? [];
        $item = $cart[$key] ?? $snapshot;

        $oldCount = (int) ($snapshot['count'] ?? 0);
        // Ключа нет в актуальной корзине — позиция удалена целиком, количество после
        // изменения равно нулю. Поля самого $item остаются снимком: их читает
        // getProductData() как данные товара, к которому относится событие.
        $newCount = isset($cart[$key]) ? (int) $item['count'] : 0;

        $item['count_change'] = '';
        if ($newCount < $oldCount) {
            $item['count_change'] = 'remove';
        } elseif ($newCount > $oldCount) {
            $item['count_change'] = 'add';
        }
        $item['count_diff'] = abs($newCount - $oldCount);

        $_SESSION['ueb']['cart'] = $cart;
        $isCartEvent = (bool) preg_match('/msOn(AddToCart|ChangeInCart|RemoveFromCart)$/', $eventName);
        $needStatus = !$isCartEvent || (int) $this->modx->getOption('ueb_cart_event_status', null, 1) !== 0;
        return [
            'products' => $cart,
            'status' => $needStatus ? $this->miniShop2->cart->status() : [],
            'item' => $item
        ];
    }

    /**
     * @return int
     */
    private function getOrderId(): int
    {
        // Id из запроса (и сессионный msorder, который туда пишут проекты) — только свой заказ;
        // orderId ставит плагин пакета при оформлении в сессии покупателя.
        $orderId = (int)($_REQUEST['msorder'] ?? 0) ?: (int)($_SESSION['ueb']['msorder'] ?? 0);
        if ($orderId && !$this->orderAccess->isOwned($orderId)) {
            $orderId = 0;
        }
        $orderId = $orderId ?: $this->orderAccess->remembered();
        $msOrder = $this->properties['msOrder'] ?? $this->properties['order'] ?? null;

        if ($msOrder instanceof \msOrder) {
            $orderId = $msOrder->get('id');
        }
        if ($msOrder instanceof \msOrderHandler) {
            $orderData = $msOrder->get();
            $orderId = (int) ($orderData['id'] ?? 0);
        }
        return $orderId ?: 0;
    }

    /**
     * @param $eventName
     * @return array
     */
    public function getProductsData($eventName): array
    {
        if (!($this->miniShop2 instanceof \miniShop2)) {
            return [];
        }
        $output = [];

        if (!empty($_REQUEST['ids'])) {
            $options = $this->getRequestOptions();
            foreach ($this->resourceAccess->visible($this->request->ids($_REQUEST['ids'])) as $id) {
                $output[] = $this->getProductData([
                    'product_id' => $id,
                    'options' => is_array($options[$id] ?? null) ? $options[$id] : [],
                    'mid' => is_array($_REQUEST[$id] ?? null) ? (int) ($_REQUEST[$id]['mid'] ?? 0) : 0
                ]);
            }
            return $output;
        }

        $orderId = $this->getOrderId();
        if (!$orderId) {
            if (strpos($eventName, 'Cart') === false) {
                return [];
            }
            if (!empty($this->properties['key'])) {
                $output[] = $this->getProductData($this->output['cartData']['item']);
            }else{
                $cart = $this->miniShop2->cart->get();
                foreach ($cart as $product) {
                    $output[] = $this->getProductData($product);
                }
            }

        } else {
            foreach ((new OrderReader($this->modx, $this->query))->products($orderId) as $product) {
                $output[] = $this->getProductData($product);
            }
        }

        return $output;
    }

    /**
     * @param array $product
     * @return array
     */
    public function getProductData(array $product): array
    {
        $hasOwnPrice = isset($product['price']);
        $productId = (int) ($product['product_id'] ?? 0) ?: (int) ($product['id'] ?? 0);
        // Со своей ценой приходит строка корзины или заказа покупателя; остальное — запрос
        // к каталогу, в нём только то, что посетителю и так видно на сайте.
        if (!$hasOwnPrice && !$this->resourceAccess->isVisible($productId)) {
            return [];
        }
        $product = array_merge($this->getResourceData(['id' => $productId]), $product);

        if ($this->msop && empty($product['variant'])) {
            $product['variant'] = $this->getProductVariant($product);
        }

        // Позиция корзины и позиция заказа приносят свою цену — она уже учитывает
        // модификацию и скидки, пересчитывать её нельзя. Ветки, собранные из ресурса
        // (листинг по $_REQUEST['ids'], вызовы getProductData() снаружи), цены не
        // приносят вовсе и получают из msProductData цену товара, а не цену показа.
        if ($this->msop && !$hasOwnPrice && ($product['class_key'] ?? '') === 'msProduct') {
            $product['price'] = $this->getShowPrice($product);
        }

        $product['cost'] = (float) ($product['price'] ?? 0) * (float) ($product['count'] ?? 0);

        $this->product = [
            'id' => $product['id'] ?? null,
            'name' => $product['pagetitle'] ?? null,
            'price' => $product['price'] ?? null,
            'quantity' => $product['count'] ?? null,
            'weight' => $product['weight'] ?? null,
            'cost' => $product['cost'],
            'url' => $product['url'] ?? null,
            'brand' => $product['vendor_name'] ?? null,
            'category' => $product['category'] ?? null,
            'options' => $product['options'] ?? null,
            'variant' => $product['variant'] ?? null,
            'position' => $product['menuindex'] ?? null,
            'list' => $product['category'] ?? null,
            'count_diff' => $product['count_diff'] ?? null,
        ];

        $this->modx->invokeEvent('OnUebGetProductData', [
            'product' => $this->product,
            'EventBus' => &$this
        ]);

        $product = $this->translitArray($this->product);

        return $this->filterArray($product);
    }

    public function getProductVariant(array $product): array
    {
        $output = [];
        if ($modificationId = $this->getModificationId($product)) {
            $output = $this->getModificationById($modificationId);
        } elseif (isset($product['options'])) {
            $output = $this->getModificationByOptions($product);
        }
        return $this->filterArray($output);
    }

    /**
     * Идентификатор выбранной модификации из данных товара.
     *
     * Ключ `mid` читается наравне с `modification`: getProductsData() кладёт во
     * входной массив именно его ($_REQUEST[<id>]['mid'] у карточки листинга), и
     * раньше выбранная в листинге модификация здесь терялась.
     *
     * @param array $product
     * @return int
     */
    public function getModificationId(array $product): int
    {
        return (int)($product['options']['modification'] ?? 0)
            ?: (int)($product['modification'] ?? 0)
            ?: (int)($product['mid'] ?? 0);
    }

    /**
     * Цена показа товара — та, которую покупатель видит в карточке и в листинге.
     *
     * Правило расчёта целиком принадлежит msOptionsPrice: getCostByModification()
     * применяет тип модификации (абсолютная цена, надбавка, скидка, процент),
     * учитывает настройку msoptionsprice_allow_zero_cost и по пути зовёт события
     * msopOnBeforeGetCost/msopOnAfterGetCost, поэтому чужие наценки и скидки не
     * теряются. Здесь только выбор модификации: выбрана — считаем по ней, не
     * выбрана — берём минимум по активным, модификаций нет — цена товара.
     *
     * $isAjax = false отдаёт число, а не отформатированную строку вида "119.00":
     * цена уходит в дата-слой аналитики, где строка ломает арифметику.
     *
     * @param array $product данные ресурса (modResource + msProductData)
     * @return float
     */
    public function getShowPrice(array $product): float
    {
        $price = (float) ($product['price'] ?? 0);
        $productId = (int) ($product['product_id'] ?? 0) ?: (int) ($product['id'] ?? 0);
        if (!$this->msop || !$productId) {
            return $price;
        }

        // Подбор по опциям — только когда опции пришли выбором покупателя, то есть
        // массивом. У msProductData есть собственное поле options со ВСЕМИ опциями
        // товара строкой JSON; подбор по нему возвращает произвольную модификацию,
        // и цена показа получилась бы случайной.
        if ($modificationId = $this->getModificationId($product)) {
            $modification = $this->getModificationById($modificationId);
        } elseif (!empty($product['options']) && is_array($product['options'])) {
            $modification = $this->getModificationByOptions($product);
        } else {
            $modification = [];
        }

        if ($modification) {
            return $this->getCostByModification($productId, $price, $modification);
        }

        $prices = [];
        foreach ($this->getActiveModifications($productId) as $activeModification) {
            $prices[] = $this->getCostByModification($productId, $price, $activeModification);
        }
        if (!$prices) {
            return $price;
        }

        // Нулевая цена модификации — это либо распроданный вариант, либо незаполненная
        // карточка: показывать её как цену товара нечестно, поэтому минимум берётся
        // среди положительных. Все нули — отдавать нечего, возвращаем как есть.
        $positive = array_filter($prices, function ($cost) {
            return $cost > 0;
        });

        return $positive ? min($positive) : min($prices);
    }

    /**
     * @param int $productId
     * @param float $price
     * @param array $modification
     * @return float
     */
    private function getCostByModification(int $productId, float $price, array $modification): float
    {
        $cost = $this->msop->getCostByModification($productId, $price, $modification, false);

        // msopOnBeforeGetCost/msopOnAfterGetCost могут отбить расчёт — тогда метод
        // возвращает не число, а текст ошибки. Цена товара честнее нуля.
        return is_numeric($cost) ? (float)$cost : $price;
    }

    /**
     * Активные модификации товара.
     *
     * Без кэша осознанно: цена и активность модификации меняются чаще, чем
     * сбрасывается кэш пакета, а выборка идёт по индексу rid.
     *
     * @param int $productId
     * @return array
     */
    public function getActiveModifications(int $productId): array
    {
        $q = $this->modx->newQuery('msopModification');
        $q->select($this->modx->getSelectColumns('msopModification', 'msopModification'));
        $q->where([
            'rid' => $productId,
            'active' => 1
        ]);
        return $this->execute($q, 'fetchAll') ?: [];
    }

    /**
     * @param int $id
     * @return array
     */
    public function getModificationById(int $id): array
    {
        $hash = md5('msopModification' . $id);
        if ($this->useCache && $output = $this->modx->cacheManager->get($hash, $this->cacheOptions)) {
            return $output;
        }
        $q = $this->modx->newQuery('msopModification');
        $q->select($this->modx->getSelectColumns('msopModification', 'msopModification'));
        $q->where(['id' => $id]);
        if ($output = $this->execute($q)) {
            $this->modx->cacheManager->set($hash, $output, $this->cacheExpireTime, $this->cacheOptions);
            return $output;
        }

        return [];
    }

    /**
     * @param array $data
     * @return array
     */
    public function getModificationByOptions(array $data): array
    {
        if (!$this->msop) {
            return [];
        }
        $productId = (int) ($data['product_id'] ?? 0) ?: (int) ($data['id'] ?? 0);
        $hash = md5(strtolower($productId . serialize($data['options'])));
        if ($this->useCache && $output = $this->modx->cacheManager->get($hash, $this->cacheOptions)) {
            return $output;
        }
        $excludeIds = array(0);
        $excludeType = array(0, 2, 3);
        if (!is_array($data['options'])) {
            $data['options'] = json_decode($data['options'], true);
        }
        if (!$modification = $this->msop->getModificationByOptions($productId, $data['options'], null, $excludeIds, $excludeType)) {
            return [];
        }

        $this->modx->cacheManager->set($hash, $modification, $this->cacheExpireTime, $this->cacheOptions);
        return $modification;
    }

    /**
     * @param string|null $string
     * @return string
     */
    public function getTranslitString(?string $string): string
    {
        if (!$string) {
            return '';
        }

        $r = $this->modx->newObject('modResource');
        $string = $r->cleanAlias($string);
        unset($r);
        return $string;
    }

    /**
     * @param \xPDOQuery|string $query запрос xPDO (выполняется с привязкой параметров) или готовый SQL
     * @param string|null $method
     * @param array $fetchType
     * @return array|string
     */
    public function execute($query, ?string $method = 'fetch', array $fetchType = [\PDO::FETCH_ASSOC])
    {
        return $this->query->run($query, (string) $method, (int) reset($fetchType));
    }

    /**
     * @param \xPDOQuery $q
     * @return string
     */
    public function getSQL(\xPDOQuery $q): string
    {
        $q->prepare();
        $sql = $q->toSQL();
        $sql = str_replace('``,', '', $sql);

        if (!empty($this->replacements)) {
            foreach ($this->replacements as $k => $v) {
                $sql = str_replace($k, $v, $sql);
            }
            $this->replacements = [];
        }
        if ($this->debug && $this->sessionId === session_id()) {
            $this->logging->write(__METHOD__ . ':' . __LINE__, 'SQL: ' . $q->query['command'] . ' ' . $q->getClass(), [], false, 'debug', 'events');
        }
        return $sql;
    }

    /**
     * @param array $array
     * @return array
     */
    public function filterArray(array $array): array
    {
        if (empty($array)) {
            return [];
        }
        return array_filter($array, static function ($value): bool {
            return !is_scalar($value) && $value !== null || !in_array((string) $value, ['', '0'], true);
        });
    }

    /**
     * @param array $array
     * @return array
     */
    public function translitArray(array $array):array {
        if(empty($this->translit) || empty($array)) {
            return $array;
        }

        foreach ($this->translit as $key) {
            $path = explode('.', $key);
            $target = &$array;

            foreach ($path as $segment) {
                $target = &$target[$segment];
            }

            $target = $this->getTranslitString($target);
            unset($target);
        }

        return $array;
    }

    /** Оформленный заказ: его события покупатель получит на странице благодарности. */
    public function rememberOrder(int $orderId): void
    {
        $this->orderAccess->remember($orderId);
    }

    /** Выход из учётной записи: заказ и непрочитанные события следующему посетителю не достаются. */
    public function forgetVisitor(): void
    {
        $this->orderAccess->forget();
        $this->eventstore->clearBranch($this->branch);
    }

    /**
     * @return void
     */
    public function cleanCache(): void
    {
        $this->modx->cacheManager->clean($this->cacheOptions);
    }
}
