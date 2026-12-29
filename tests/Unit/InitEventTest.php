<?php

use PHPUnit\Framework\TestCase;
use UniversalEventBus\EventBus;

class InitEventTest extends TestCase
{
    /** Плагин страницы создаёт шину, затем смотрит, на каком он событии. */
    public function testPluginKeepsItsOwnEventAfterSitePluginOnInit(): void
    {
        $modx = new class (['ueb_debug' => false]) extends modX {
            public $event;
            /** @var array[] */
            public $invoked = [];

            public function invokeEvent($name, array $params = [])
            {
                $this->event = (object) ['name' => $name];
                $this->invoked[] = [$name, $params['branch']];

                return [];
            }

            public function getService($name)
            {
                return new class {
                    public function getRegister()
                    {
                        return new stdClass();
                    }
                };
            }
        };
        $page = $modx->event = (object) ['name' => 'OnLoadWebDocument'];

        new EventBus($modx, ['onReading' => true, 'branch' => 'b1']);

        self::assertSame([['OnUebInit', 'b1']], $modx->invoked);
        self::assertSame($page, $modx->event);
    }
}
