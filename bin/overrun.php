<?php
declare(strict_types=1);

/**
 * Grows the contents still live on Twitch past their planned end, and
 * moves what comes after them later (see LiveTracker::overrun). Run it
 * every minute (the container's background loop does):
 *
 *     php bin/overrun.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

Config::load();

$grown = LiveTracker::overrun();

if ($grown > 0) {
    echo "Overrun: {$grown} content(s) grown.\n";
}
