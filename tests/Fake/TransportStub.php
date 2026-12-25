<?php

/** Пакет MODX: ровно то, что нужно резолверам и валидаторам. */
class xPDOTransport
{
    const PACKAGE_ACTION = 'package_action';
    const ACTION_INSTALL = 0;
    const ACTION_UPGRADE = 1;
    const ACTION_UNINSTALL = 2;
    const PREEXISTING_MODE = 'preexisting_mode';
    const PRESERVE_PREEXISTING = 0;
    const RESTORE_PREEXISTING = 2;

    public $xpdo;
    public $vehicles = [];

    public function __construct($xpdo)
    {
        $this->xpdo = $xpdo;
    }
}
