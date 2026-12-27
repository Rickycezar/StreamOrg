<?php
declare(strict_types=1);

/**
 * Has the chat bot warn the channels live now that the server restarts,
 * and tell them when it is back (RestartNotice).
 *
 *     php bin/restart_notice.php going 5          shows what it would say, 5 minutes before
 *     php bin/restart_notice.php going 5 --send   says it
 *     php bin/restart_notice.php back [--send]    in the channels warned that are still live
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

Config::load();

$which   = $argv[1] ?? '';
$minutes = (int) ($argv[2] ?? 0);
$send    = in_array('--send', $argv, true);

if (!in_array($which, ['going', 'back'], true) || ($which === 'going' && ($minutes < 1 || $minutes > 60))) {
    fwrite(STDERR, "Usage: php bin/restart_notice.php going <minutes> [--send] | back [--send]\n");
    exit(1);
}

$plan = RestartNotice::plan($which, $minutes);

foreach ($plan as $p) {
    echo "{$p['name']} ({$p['locale']}): {$p['text']}\n";
}

if ($send) {
    RestartNotice::send($which, $plan);
}

echo count($plan) . ' channel(s), ' . ($send ? 'sent' : 'not sent: add --send') . ".\n";
