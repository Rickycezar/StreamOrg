<?php
declare(strict_types=1);

use MaxMind\Db\Reader;

/**
 * Where an IP address is, from local copies of DB-IP's free country and
 * network (ASN) databases (CC BY 4.0, https://db-ip.com), read with
 * MaxMind's reader. Nothing is asked of any outside service per address:
 * bin/geoip_update.php downloads the databases once a month into DIR.
 *
 * Without the files (or for private and reserved addresses) everything is
 * unknown: an empty country and network. Country names are kept in
 * geo_countries as they are first seen, in English and Portuguese.
 */
final class GeoIp
{
    /** Where the database files live (the tmp volume survives deploys). */
    public const DIR = 'tmp/geoip';

    /** The databases, by what they answer. */
    public const FILES = ['country' => 'dbip-country.mmdb', 'asn' => 'dbip-asn.mmdb'];

    /** @var array<string, Reader|false> */
    private static array $readers = [];

    /** @var array<string, string> names seen in this request, by code */
    private static array $seen = [];

    /** The full path of a database file. */
    public static function path(string $which): string
    {
        return dirname(__DIR__) . '/' . self::DIR . '/' . self::FILES[$which];
    }

    /** Whether the country database is there. */
    public static function available(): bool
    {
        return is_file(self::path('country'));
    }

    /**
     * The country (ISO code) and network of an address; empty when unknown.
     *
     * @return array{country:string, asn:string}
     */
    public static function lookup(?string $ip): array
    {
        $ip = trim((string) $ip);

        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return ['country' => '', 'asn' => ''];
        }

        $country = '';
        $asn     = '';

        try {
            $record = self::reader('country')?->get($ip);

            if (is_array($record) && isset($record['country']['iso_code'])) {
                $country = strtoupper((string) $record['country']['iso_code']);
                self::remember($country, $record['country']['names'] ?? []);
            }

            $net = self::reader('asn')?->get($ip);

            if (is_array($net) && isset($net['autonomous_system_number'])) {
                $asn = 'AS' . (int) $net['autonomous_system_number'] . ' ' . mb_substr((string) ($net['autonomous_system_organization'] ?? ''), 0, 80);
            }
        } catch (Throwable) {
        }

        return ['country' => $country, 'asn' => trim($asn)];
    }

    /** A country's name in the page's language, from its code; "Unknown" for none. */
    public static function name(string $code): string
    {
        static $names = null;

        if ($code === '') {
            return __('ui.usage.unknown_country');
        }

        $names ??= Database::connection()->query('SELECT code, name_en, name_pt FROM geo_countries')->fetchAll(PDO::FETCH_UNIQUE);
        $row     = $names[$code] ?? null;

        if ($row === null) {
            return $code;
        }

        return str_starts_with(Lang::locale(), 'pt') ? $row['name_pt'] : $row['name_en'];
    }

    /** A country's flag (regional indicator letters), or a globe for none. */
    public static function flag(string $code): string
    {
        if (!preg_match('/^[A-Z]{2}$/', $code)) {
            return '🌐';
        }

        return mb_chr(0x1F1E6 + ord($code[0]) - 65) . mb_chr(0x1F1E6 + ord($code[1]) - 65);
    }

    /** Forgets the open databases (after an update, and in tests). */
    public static function reset(): void
    {
        self::$readers = [];
    }

    private static function reader(string $which): ?Reader
    {
        if (!array_key_exists($which, self::$readers)) {
            $file = self::path($which);
            self::$readers[$which] = is_file($file) ? new Reader($file) : false;
        }

        return self::$readers[$which] ?: null;
    }

    /** @param array<string, string> $names */
    private static function remember(string $code, array $names): void
    {
        if (isset(self::$seen[$code]) || !preg_match('/^[A-Z]{2}$/', $code)) {
            return;
        }

        self::$seen[$code] = $code;

        Database::connection()->prepare('INSERT INTO geo_countries (code, name_en, name_pt) VALUES (?, ?, ?) ON CONFLICT (code) DO NOTHING')
            ->execute([$code, (string) ($names['en'] ?? $code), (string) ($names['pt-BR'] ?? $names['en'] ?? $code)]);
    }
}
