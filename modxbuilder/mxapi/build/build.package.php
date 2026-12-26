#!/usr/bin/env php
<?php
$mtime = microtime(true);
$tstart = $mtime;
set_time_limit(0);

$buildConfig = include dirname(__FILE__) . '/config/config.inc.php';
require_once $buildConfig['tools_root'] . "modxbuilder.class.php";


// Инициализируем MODx
include_once $buildConfig['modx_root'] . 'core/config/config.inc.php';
include_once $buildConfig['modx_root'] . 'core/model/modx/modx.class.php';

$modx= new modX();
$modx->initialize('mgr');
$modx->setLogLevel(modX::LOG_LEVEL_INFO);
$modx->setLogTarget(XPDO_CLI_MODE ? 'ECHO' : 'HTML');

$modxBuilder = new modxBuilder($modx,$buildConfig);

//Сборка компонента
try {
    $modxBuilder->buildComponent();
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

// Архив без элементов ставится без ошибок, поэтому проверяем его здесь; негодный удаляем
$archive = MODX_CORE_PATH . 'packages/' . strtolower(str_replace(' ', '', $buildConfig['real_package_name']))
    . "-{$buildConfig['package_version']}-{$buildConfig['package_release']}.transport.zip";
$missingElements = include __DIR__ . '/check.archive.php';
$missing = $missingElements($archive, include __DIR__ . '/data/elements.php');
if ($missing) {
    if (is_file($archive)) {
        unlink($archive);
    }
    fwrite(STDERR, 'Сборка остановлена, в архиве нет: ' . implode(', ', $missing) . "\n");
    exit(1);
}
