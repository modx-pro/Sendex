<?php

if (!class_exists('xPDOTransport')) {
    class xPDOTransport
    {
        public const ACTION_INSTALL = 'install';
        public const ACTION_UPGRADE = 'upgrade';
        public const ACTION_UNINSTALL = 'uninstall';
        public const PACKAGE_ACTION = 'package_action';
    }
}
