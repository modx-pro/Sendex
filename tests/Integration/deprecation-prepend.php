<?php

/**
 * auto_prepend_file for every integration process (#175).
 *
 * Records PHP deprecations raised before MODX installs its own error handler; the handler is
 * re-installed after MODX initialize() and also mirrors deprecations to the PHP error log, so
 * tests/Integration/assert-logs.php can scan JSONL/PHP/MODX logs without losing post-boot ones.
 */

require_once __DIR__ . '/lib.php';

it_install_deprecation_handler();
