<?php
declare(strict_types=1);

/**
 * Collects Twitch's numbers for the current hour when they are due
 * (TwitchHours): run every minute from a loop of its own in the container,
 * as a collection takes a few minutes and must not hold the other jobs.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

Config::load();

try {
    $done = TwitchHours::run();
} catch (RuntimeException $e) {
    fwrite(STDERR, 'Twitch hours: ' . $e->getMessage() . "\n");
    exit(1);
}

if ($done !== null) {
    echo "Twitch hours: {$done['streams']} streams in {$done['categories']} categories, {$done['seconds']}s.\n";
}
