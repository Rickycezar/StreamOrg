<?php
declare(strict_types=1);

/**
 * Maintenance mode from the server, for when the site is locked and the
 * way in is lost (see Maintenance).
 *
 *     php bin/maintenance.php status    whether it is on, and the allowed addresses
 *     php bin/maintenance.php off       unlocks the site
 *     php bin/maintenance.php on        locks it (administrators still get in)
 */

require dirname(__DIR__) . '/vendor/autoload.php';

Config::load();

$command = $argv[1] ?? 'status';

switch ($command) {
    case 'on':
    case 'off':
        Settings::set('maintenance', $command === 'on' ? '1' : '0', null);
        echo 'Maintenance mode is ', $command, ".\n";
        break;
    case 'status':
        echo 'Maintenance mode: ', Maintenance::on() ? 'on' : 'off', "\n";
        echo 'Viewer area open: ', Maintenance::viewersOpen() ? 'yes' : 'no', "\n";
        echo 'Allowed addresses: ', implode(', ', Maintenance::allowed()) ?: '-', "\n";
        break;
    default:
        fwrite(STDERR, "Usage: php bin/maintenance.php status|on|off\n");
        exit(1);
}
