<?php
// don't call the file directly
if (!defined('WP_UNINSTALL_PLUGIN')) exit();

require_once __DIR__ . '/vendor/autoload.php';
\CodeFaeries\AdventCalendar\Updater::uninstall();
