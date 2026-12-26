<?php
/**
 * Чего из elements.php не хватает в собранном архиве. Сборка вызывает проверку сама.
 *   php check.archive.php <transport.zip>
 *
 * @param string $archive
 * @param array $expected содержимое data/elements.php
 * @return string[] пустой список — все элементы на месте
 */
$missingElements = static function ($archive, array $expected) {
    $zip = new ZipArchive();
    if (!is_file($archive) || $zip->open($archive) !== true) {
        return ["архив не открывается: $archive"];
    }
    $found = [];
    $collect = static function (array $vehicle) use (&$collect, &$found) {
        $object = json_decode($vehicle['object'], true);
        $events = [];
        foreach (!empty($vehicle['related_objects']) && is_array($vehicle['related_objects']) ? $vehicle['related_objects'] : [] as $items) {
            foreach ($items as $item) {
                if ($item['class'] === 'modPluginEvent') {
                    $events[] = json_decode($item['object'], true)['event'];
                } else {
                    $collect($item);
                }
            }
        }
        $code = $vehicle['class'] === 'modPlugin' ? 'plugincode' : 'snippet';
        if (isset($object['name']) && !empty($object[$code])) {
            $found[$vehicle['class']][$object['name']] = $events;
        }
    };
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (strpos($name, '/modCategory/') === false || substr($name, -8) !== '.vehicle') {
            continue;
        }
        $file = tempnam(sys_get_temp_dir(), 'vehicle');
        file_put_contents($file, $zip->getFromIndex($i));
        $collect(include $file);
        unlink($file);
    }
    $zip->close();

    $missing = [];
    foreach ($expected as $class => $elements) {
        foreach ($elements as $name => $element) {
            if (!isset($found[$class][$name])) {
                $missing[] = "$class $name";
                continue;
            }
            $lost = array_diff(isset($element['events']) ? $element['events'] : [], $found[$class][$name]);
            foreach ($lost as $event) {
                $missing[] = "$class $name: событие $event";
            }
        }
    }

    return $missing;
};

if (PHP_SAPI === 'cli' && isset($argv[1]) && realpath($argv[0]) === __FILE__) {
    $missing = $missingElements($argv[1], include __DIR__ . '/data/elements.php');
    fwrite($missing ? STDERR : STDOUT, $missing ? "В архиве нет: " . implode(', ', $missing) . "\n" : "Элементы архива на месте\n");
    exit($missing ? 1 : 0);
}

return $missingElements;
