<?php
/**
 * Плагины перечислены в elements.php: из базы стенда сборка ничего не берёт.
 *
 * @var modxBuilder $this
 */
$loadElements = include __DIR__ . '/load.elements.php';

$plugins = [];
foreach ($loadElements('modPlugin', $this->config['source_core'] . 'elements/') as $name => $element) {
    $pluginEvents = [];
    foreach ($element['events'] as $eventName) {
        $pluginEvent = $this->modx->newObject('modPluginEvent');
        $pluginEvent->fromArray(['pluginid' => 0, 'event' => $eventName, 'priority' => 0, 'propertyset' => 0], '', true, true);
        $pluginEvents[] = $pluginEvent;
    }
    $plugin = $this->modx->newObject('modPlugin');
    $plugin->fromArray([
        'name' => $name,
        'description' => $element['description'],
        'plugincode' => "\$file = MODX_CORE_PATH . 'components/mxapi/elements/{$element['file']}';\n"
            . 'if (is_readable($file)) { include $file; }',
        'static' => 0,
        'disabled' => 0,
    ]);
    $plugin->addMany($pluginEvents);
    $plugins[] = $plugin;
}

return $plugins;
