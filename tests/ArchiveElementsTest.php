<?php

namespace MxApi\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Плагин попадает в архив из файлов репозитория, без базы стенда; архив без него сборка не выпускает.
 */
class ArchiveElementsTest extends TestCase
{
    private const BUILD = __DIR__ . '/../modxbuilder/mxapi/build/';
    private const CORE = __DIR__ . '/../core/components/mxapi/';

    /** Сборщик без базы: обращение к getObject — ошибка теста. */
    private function load(string $file, string $core = self::CORE): array
    {
        $builder = new class {
            public $config;
            public $modx;

            public function load(string $file): array
            {
                return include $file;
            }
        };
        $builder->config = ['source_core' => $core];
        $builder->modx = new class {
            public function newObject(string $class): object
            {
                return new class ($class) {
                    public $class;
                    public $data = [];
                    public $many = [];

                    public function __construct(string $class)
                    {
                        $this->class = $class;
                    }

                    public function fromArray(array $data): void
                    {
                        $this->data = $data;
                    }

                    public function addMany(array $many): void
                    {
                        $this->many = $many;
                    }
                };
            }
        };

        return $builder->load(self::BUILD . "data/transport.$file.php");
    }

    /** @param array|bool $related как в vehicle MODX: вложенные объекты или true, когда их нет */
    private function missing($related): array
    {
        $file = tempnam(sys_get_temp_dir(), 'pkg');
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::OVERWRITE);
        $category = ['class' => 'modCategory', 'object' => '{"category":"mxApi"}', 'related_objects' => $related];
        $zip->addFromString('mxapi/modCategory/a.vehicle', '<?php return ' . var_export($category, true) . ';');
        $zip->close();
        $missing = (include self::BUILD . 'check.archive.php')($file, include self::BUILD . 'data/elements.php');
        unlink($file);

        return $missing;
    }

    private function plugin(array $events, string $code = 'код'): array
    {
        return ['Plugins' => [[
            'class' => 'modPlugin',
            'object' => json_encode(['name' => 'mxApiUserClients', 'plugincode' => $code]),
            'related_objects' => ['PluginEvents' => array_map(static function ($event) {
                return ['class' => 'modPluginEvent', 'object' => json_encode(['event' => $event])];
            }, $events)],
        ]]];
    }

    public function testPluginComesFromRepository(): void
    {
        $plugins = $this->load('plugins');

        self::assertCount(1, $plugins);
        self::assertSame('mxApiUserClients', $plugins[0]->data['name']);
        self::assertSame(
            "\$file = MODX_CORE_PATH . 'components/mxapi/elements/plugins/plugin.mxapiuserclients.php';\n"
            . 'if (is_readable($file)) { include $file; }',
            $plugins[0]->data['plugincode']
        );
        self::assertSame(0, $plugins[0]->data['disabled']);
        self::assertCount(1, $plugins[0]->many);
        self::assertSame('OnManagerPageBeforeRender', $plugins[0]->many[0]->data['event']);
    }

    public function testNothingElseIsTakenFromStand(): void
    {
        foreach (['snippets', 'chunks', 'templates', 'tvs'] as $file) {
            self::assertSame([], $this->load($file), $file);
        }
    }

    public function testEveryElementFileIsListed(): void
    {
        $listed = array_column((include self::BUILD . 'data/elements.php')['modPlugin'], 'file');
        $onDisk = array_map(static function ($file) {
            return 'plugins/' . basename($file);
        }, glob(self::CORE . 'elements/plugins/*.php'));

        self::assertSame($onDisk, $listed);
    }

    public function testMissingFileStopsBuild(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('mxApiUserClients');
        $this->load('plugins', '/нет/');
    }

    public function testArchiveCheck(): void
    {
        self::assertSame([], $this->missing($this->plugin(['OnManagerPageBeforeRender'])));
        self::assertSame(['modPlugin mxApiUserClients'], $this->missing(true), 'архив без элементов, как 1.3.2');
        self::assertSame(['modPlugin mxApiUserClients'], $this->missing($this->plugin(['OnManagerPageBeforeRender'], '')));
        self::assertSame(['modPlugin mxApiUserClients: событие OnManagerPageBeforeRender'], $this->missing($this->plugin([])));
    }

    public function testBrokenArchive(): void
    {
        self::assertCount(1, (include self::BUILD . 'check.archive.php')('/нет.zip', []));
    }
}
