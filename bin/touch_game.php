<?php
declare(strict_types=1);

/**
 * The quiet update of one game picked for a key or content (GameUpkeep::
 * touch), started by the page in the background at low priority. Prints
 * nothing; a failure is only written to the error log.
 *
 * Usage: php bin/touch_game.php <game id>
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

$_SESSION = [];
$gameId = (int) ($argv[1] ?? 0);

if ($gameId <= 0) {
    exit(1);
}

try {
    GameUpkeep::touch(Database::connection(), $gameId);
} catch (Throwable $e) {
    ErrorLog::note("game #{$gameId} quiet update: " . $e->getMessage());
    exit(1);
}
