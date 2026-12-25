<?php
/**
 * Плагин, выключенный на сайте до обновления, остаётся выключенным (см. validators/validator.plugin.php).
 * @var xPDOTransport $transport
 * @var array $options
 */
if ($transport->xpdo && $options[xPDOTransport::PACKAGE_ACTION] !== xPDOTransport::ACTION_UNINSTALL
    && $transport->xpdo->getOption('mxapi.plugin_was_disabled')) {
    $transport->xpdo->setOption('mxapi.plugin_was_disabled', false);
    $plugin = $transport->xpdo->getObject('modPlugin', ['name' => 'mxApiUserClients']);
    if ($plugin) {
        $plugin->set('disabled', 1);
        return $plugin->save();
    }
}
return true;
