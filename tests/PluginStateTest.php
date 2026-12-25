<?php

namespace {
    if (!class_exists('xPDOTransport', false)) {
        class xPDOTransport
        {
            const PACKAGE_ACTION = 'package_action';
            const ACTION_INSTALL = 0;
            const ACTION_UPGRADE = 1;
            const ACTION_UNINSTALL = 2;

            public $xpdo;

            public function __construct($xpdo)
            {
                $this->xpdo = $xpdo;
            }
        }
    }
}

namespace MxApi\Tests {

    use MxApi\Tests\Fake\PluginSite;
    use PHPUnit\Framework\TestCase;

    require_once __DIR__ . '/Fake/PluginSite.php';

    /**
     * Обновление пакета не включает плагин, выключенный на сайте.
     */
    class PluginStateTest extends TestCase
    {
        private function runFile(PluginSite $site, string $file, int $action = \xPDOTransport::ACTION_UPGRADE)
        {
            return (static function (\xPDOTransport $transport, array $options, string $file) {
                return include dirname(__DIR__) . '/modxbuilder/mxapi/build/' . $file;
            })(new \xPDOTransport($site), [\xPDOTransport::PACKAGE_ACTION => $action], $file);
        }

        public function testDisabledPluginStaysDisabled()
        {
            foreach ([\xPDOTransport::ACTION_INSTALL, \xPDOTransport::ACTION_UPGRADE] as $action) {
                $site = new PluginSite('mxApiUserClients', 1);
                self::assertTrue($this->runFile($site, 'validators/validator.plugin.php', $action));
                $site->disabled = 0;
                // второй вызов — для события плагина, запись уже обновлена
                $this->runFile($site, 'validators/validator.plugin.php', $action);
                self::assertTrue($this->runFile($site, 'resolvers/resolver.plugin.php', $action));
                self::assertSame(1, $site->disabled);
                self::assertFalse($site->getOption('mxapi.plugin_was_disabled'));
            }
        }

        public function testEnabledPluginStaysEnabled()
        {
            $site = new PluginSite('mxApiUserClients', 0);
            $this->runFile($site, 'validators/validator.plugin.php');
            self::assertTrue($this->runFile($site, 'resolvers/resolver.plugin.php'));
            self::assertSame(0, $site->disabled);
        }

        public function testSaveErrorIsReported()
        {
            $site = new PluginSite('mxApiUserClients', 0);
            $site->setOption('mxapi.plugin_was_disabled', true);
            $site->saves = false;
            self::assertFalse($this->runFile($site, 'resolvers/resolver.plugin.php'));

            $site = new PluginSite('другой', 0);
            $site->setOption('mxapi.plugin_was_disabled', true);
            self::assertTrue($this->runFile($site, 'resolvers/resolver.plugin.php'), 'плагина нет — не ошибка');
        }

        public function testUninstallDoesNothing()
        {
            $site = new PluginSite('mxApiUserClients', 1);
            $this->runFile($site, 'validators/validator.plugin.php', \xPDOTransport::ACTION_UNINSTALL);
            self::assertNull($site->getOption('mxapi.plugin_was_disabled'));
            $site->disabled = 0;
            $site->setOption('mxapi.plugin_was_disabled', true);
            $this->runFile($site, 'resolvers/resolver.plugin.php', \xPDOTransport::ACTION_UNINSTALL);
            self::assertSame(0, $site->disabled);
        }
    }
}
