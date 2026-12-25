<?php

use PHPUnit\Framework\TestCase;

/**
 * Удаление пакета убирает его записи и только их; обновление и режим «восстановить» записей не трогают.
 */
class UninstallTest extends TestCase
{
    private const OWN = [
        ['modPlugin', ['name' => 'UniversalEventBus']],
        ['modMenu', ['text' => 'own', 'namespace' => 'universaleventbus']],
        ['modSystemSetting', ['key' => 'own', 'namespace' => 'universaleventbus']],
        ['modContextSetting', ['key' => 'own', 'namespace' => 'universaleventbus']],
        ['modCategory', ['category' => 'UniversalEventBus']],
        ['modNamespace', ['name' => 'universaleventbus']],
        ['modEvent', ['name' => 'OnUebInit']],
    ];

    private const FOREIGN = [
        ['modPlugin', ['name' => 'shopPlugin']],
        ['modMenu', ['text' => 'shop', 'namespace' => 'minishop2']],
        ['modSystemSetting', ['key' => 'shop', 'namespace' => 'minishop2']],
        ['modContextSetting', ['key' => 'shop', 'namespace' => 'core']],
        ['modCategory', ['category' => 'miniShop2']],
        ['modNamespace', ['name' => 'minishop2']],
        ['modEvent', ['name' => 'msOnCreateOrder']],
    ];

    private const VEHICLES = [
        ['class' => 'modNamespace', 'native_key' => 'universaleventbus'],
        ['class' => 'modEvent', 'native_key' => 'OnUebInit'],
        ['class' => 'modSystemSetting', 'native_key' => 'msOnCreateOrder'],
    ];

    /** @return array записи, которые остались на сайте */
    private function left(array $options, array $vehicles = self::VEHICLES): array
    {
        $site = new class (array_merge(self::OWN, self::FOREIGN)) {
            public $rows;
            public $emptyLists = 0;

            public function __construct(array $rows)
            {
                $this->rows = $rows;
            }

            public function getCollection($class, array $where)
            {
                $field = key($where);
                $values = (array)$where[$field];
                $field = str_replace(':IN', '', $field);
                $this->emptyLists += (int)!$values;
                $found = [];
                foreach ($this->rows as $i => $row) {
                    if ($row[0] === $class && in_array($row[1][$field] ?? null, $values, true)) {
                        $found[] = new class ($this, $i) {
                            private $site;
                            private $i;

                            public function __construct($site, $i)
                            {
                                list($this->site, $this->i) = [$site, $i];
                            }

                            public function remove()
                            {
                                unset($this->site->rows[$this->i]);

                                return true;
                            }
                        };
                    }
                }

                return $found;
            }
        };
        $transport = new xPDOTransport($site);
        $transport->vehicles = $vehicles;
        $done = (static function (xPDOTransport $transport, array $options) {
            return include dirname(__DIR__, 2) . '/modxbuilder/universaleventbus/build/resolvers/resolver.uninstall.php';
        })($transport, $options);
        self::assertTrue($done);
        self::assertSame(0, $site->emptyLists, 'пустой список имён в запросе');

        return array_values($site->rows);
    }

    public function testUninstallRemovesOnlyOwnRecords(): void
    {
        $uninstall = [xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_UNINSTALL];
        self::assertSame(self::FOREIGN, $this->left($uninstall));
        self::assertSame(self::FOREIGN, $this->left($uninstall + [xPDOTransport::PREEXISTING_MODE => xPDOTransport::PRESERVE_PREEXISTING]));
    }

    public function testNoEventsInPackage(): void
    {
        $left = $this->left([xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_UNINSTALL], []);
        self::assertSame(array_merge([['modEvent', ['name' => 'OnUebInit']]], self::FOREIGN), $left);
    }

    public function testInstallAndUpgradeKeepEverything(): void
    {
        foreach ([xPDOTransport::ACTION_INSTALL, xPDOTransport::ACTION_UPGRADE] as $action) {
            self::assertSame(array_merge(self::OWN, self::FOREIGN), $this->left([xPDOTransport::PACKAGE_ACTION => $action]));
        }
    }

    public function testRestoreModeKeepsEverything(): void
    {
        self::assertSame(array_merge(self::OWN, self::FOREIGN), $this->left([
            xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_UNINSTALL,
            xPDOTransport::PREEXISTING_MODE => xPDOTransport::RESTORE_PREEXISTING,
        ]));
    }
}
