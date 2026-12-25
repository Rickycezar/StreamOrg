<?php
declare(strict_types=1);

/**
 * Keeps the chat bot's daily totals for Administration → Usage after its
 * log is cleared (14 days): run every minute from the container's job
 * loop, it does the work at most once an hour (UsageStats::rollupBot).
 */

require dirname(__DIR__) . '/vendor/autoload.php';

Config::load();

UsageStats::rollupBot();
