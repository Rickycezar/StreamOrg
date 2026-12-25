<?php
declare(strict_types=1);

/**
 * Keeps the IP location databases (GeoIp) current: DB-IP publishes its
 * free country and network databases once a month. Run every minute from
 * the container's job loop, it only downloads when this month's files are
 * not there yet, and tries at most every six hours.
 *
 *     php bin/geoip_update.php          update when due
 *     php bin/geoip_update.php --force  download now
 */

require dirname(__DIR__) . '/vendor/autoload.php';

Config::load();

$force = in_array('--force', $argv, true);
$dir   = dirname(GeoIp::path('country'));
$month = date('Y-m');
$mark  = $dir . '/month.txt';
$tried = $dir . '/tried.txt';

if (!$force && is_file($mark) && trim((string) file_get_contents($mark)) === $month) {
    exit(0);
}

if (!$force && is_file($tried) && (int) file_get_contents($tried) > time() - 6 * 3600) {
    exit(0);
}

if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
    fwrite(STDERR, "GeoIP: cannot create {$dir}\n");
    exit(1);
}

file_put_contents($tried, (string) time());

$names = ['country' => 'dbip-country-lite', 'asn' => 'dbip-asn-lite'];
$types = ['country' => 'Country', 'asn' => 'ASN'];
$done  = 0;

foreach ($names as $which => $name) {
    $target = GeoIp::path($which);
    $months = is_file($target) ? [$month] : [$month, date('Y-m', strtotime('first day of last month'))];

    foreach ($months as $m) {
        $curl = curl_init("https://download.db-ip.com/free/{$name}-{$m}.mmdb.gz");
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 120, CURLOPT_USERAGENT => 'StreamOrg GeoIP update']);
        $body = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($code !== 200 || !is_string($body) || $body === '') {
            continue;
        }

        $data = gzdecode($body);
        $temp = $target . '.new';

        if ($data === false || file_put_contents($temp, $data) === false) {
            continue;
        }

        try {
            $reader = new MaxMind\Db\Reader($temp);
            $type   = $reader->metadata()->databaseType;
            $reader->close();
        } catch (Throwable) {
            $type = '';
        }

        if (!str_contains($type, $types[$which])) {
            unlink($temp);
            continue;
        }

        rename($temp, $target);
        echo "GeoIP: {$which} database updated ({$m}).\n";
        $done += $m === $month ? 1 : 0;
        break;
    }
}

if ($done === count($names)) {
    file_put_contents($mark, $month);
    @unlink($tried);
}
