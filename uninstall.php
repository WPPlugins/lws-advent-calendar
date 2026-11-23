<?php
// don't call the file directly
if (!defined('WP_UNINSTALL_PLUGIN')) exit();

// The active Pro bundles this plugin and keeps using its boxes, openings and settings: deleting a standalone copy removes nothing.
if (defined('CODEFAERIES_ADVENT_CALENDAR_PRO_FILE')) return;

require_once __DIR__ . '/vendor/autoload.php';
\CodeFaeries\AdventCalendar\Updater::uninstall();
