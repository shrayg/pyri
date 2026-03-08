<?php
/**
 * Logging functionality for Pyri API endpoints
 * 
 * This file includes the logging functions from config.inc.php
 * to make them available for individual API endpoint imports.
 */

// Include main config which contains the flog function and LEVEL_* constants.
// Canonical log level values are defined in config/config.inc.php:
//   LEVEL_DEBUG=100, LEVEL_INFO=150, LEVEL_WARNING=200, LEVEL_ERROR=300, LEVEL_FATAL=400
// Do NOT redefine them here — all code paths must use the same values.
require_once __DIR__ . '/../../config/config.inc.php';