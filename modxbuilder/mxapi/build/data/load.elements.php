<?php
/**
 * Описания элементов одного класса из elements.php. Нет файла элемента — сборка останавливается.
 *
 * @param string $class
 * @param string $elementsPath каталог elements/ пакета
 * @return array
 */
return static function ($class, $elementsPath) {
    $all = include __DIR__ . '/elements.php';
    if (empty($all[$class])) {
        throw new RuntimeException("Сборка остановлена: в build/data/elements.php нет элементов $class.");
    }
    foreach ($all[$class] as $name => $element) {
        if (!is_file($elementsPath . $element['file'])) {
            throw new RuntimeException("Сборка остановлена: у элемента $name нет файла {$elementsPath}{$element['file']}.");
        }
    }

    return $all[$class];
};
