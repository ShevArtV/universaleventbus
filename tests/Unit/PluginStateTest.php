<?php

use PHPUnit\Framework\TestCase;

class PluginStateTest extends TestCase
{
    private const ALL = [xPDOTransport::ACTION_INSTALL, xPDOTransport::ACTION_UPGRADE];

    private function runFile(PackageModx $modx, string $file, int $action = xPDOTransport::ACTION_UPGRADE)
    {
        return (static function (xPDOTransport $transport, array $options, string $file) {
            return include dirname(__DIR__, 2) . '/modxbuilder/universaleventbus/build/' . $file;
        })(new xPDOTransport($modx), [xPDOTransport::PACKAGE_ACTION => $action], $file);
    }

    public function testDisabledPluginStaysDisabled(): void
    {
        foreach (self::ALL as $action) {
            $modx = new PackageModx();
            $plugin = $modx->add('modPlugin', ['name' => 'UniversalEventBus', 'disabled' => 1]);
            self::assertTrue($this->runFile($modx, 'validators/validator.plugin.php', $action));
            $plugin->set('disabled', 0);
            // второй вызов — для события плагина, запись уже обновлена
            $this->runFile($modx, 'validators/validator.plugin.php', $action);
            self::assertTrue($this->runFile($modx, 'resolvers/resolver.plugin.php', $action));
            self::assertSame(1, $plugin->get('disabled'));
            self::assertFalse($modx->getOption('universaleventbus.plugin_was_disabled'));
        }
    }

    public function testPluginSaveErrorIsReported(): void
    {
        $modx = new PackageModx(['universaleventbus.plugin_was_disabled' => true]);
        self::assertTrue($this->runFile($modx, 'resolvers/resolver.plugin.php'), 'плагина нет — не ошибка');
        $modx->setOption('universaleventbus.plugin_was_disabled', true);
        $modx->add('modPlugin', ['name' => 'UniversalEventBus', 'disabled' => 0]);
        $modx->saves = false;
        self::assertFalse($this->runFile($modx, 'resolvers/resolver.plugin.php'));
    }

    public function testEnabledPluginAndUninstall(): void
    {
        $modx = new PackageModx();
        $plugin = $modx->add('modPlugin', ['name' => 'UniversalEventBus', 'disabled' => 0]);
        $this->runFile($modx, 'validators/validator.plugin.php');
        $this->runFile($modx, 'resolvers/resolver.plugin.php');
        self::assertSame(0, $plugin->get('disabled'));

        $plugin->set('disabled', 1);
        $this->runFile($modx, 'validators/validator.plugin.php', xPDOTransport::ACTION_UNINSTALL);
        self::assertNull($modx->getOption('universaleventbus.plugin_was_disabled'));
        $plugin->set('disabled', 0);
        $modx->setOption('universaleventbus.plugin_was_disabled', true);
        $this->runFile($modx, 'resolvers/resolver.plugin.php', xPDOTransport::ACTION_UNINSTALL);
        self::assertSame(0, $plugin->get('disabled'));
    }
}
