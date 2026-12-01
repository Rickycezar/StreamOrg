<?php
declare(strict_types=1);

/**
 * StreamOrg's voice: short texts read aloud by the voice service (Piper,
 * the tts/ app, at tts.url with tts.token), for the overlays that speak.
 *
 * Each reading is kept as a WAV file for a day (the same text, voice and
 * speed is read once), and an overlay may ask for at most LIMIT new
 * readings a minute. Without the service (not set, or not answering)
 * nothing is read, and the overlay falls back to the computer's voice.
 */
final class Speech
{
    /** A voice's name => its Piper model and language. */
    public const VOICES = [
        'faber'    => ['model' => 'pt_BR-faber-medium', 'lang' => 'pt-BR'],
        'cadu'     => ['model' => 'pt_BR-cadu-medium', 'lang' => 'pt-BR'],
        'jeff'     => ['model' => 'pt_BR-jeff-medium', 'lang' => 'pt-BR'],
        'ljspeech' => ['model' => 'en_US-ljspeech-medium', 'lang' => 'en-US'],
        'john'     => ['model' => 'en_US-john-medium', 'lang' => 'en-US'],
        'davefx'   => ['model' => 'es_ES-davefx-medium', 'lang' => 'es-ES'],
        'ald'      => ['model' => 'es_MX-ald-medium', 'lang' => 'es-MX'],
    ];

    /** The voice for a language when the overlay leaves it to StreamOrg ("auto"), by the language's first letters. */
    private const BY_LANGUAGE = ['pt' => 'faber', 'en' => 'ljspeech', 'es' => 'davefx'];

    public const MAX_TEXT = 500;
    public const LIMIT = 30;
    private const KEEP = 86400;

    /** For tests: stands in for the voice service (model, text, rate => WAV bytes or null). */
    public static ?Closure $service = null;

    /** Whether the voice service is set up. */
    public static function available(): bool
    {
        return self::$service !== null || trim((string) Config::get('tts.url', '')) !== '';
    }

    /**
     * The voice to use: the one asked for when it exists, otherwise the
     * language's (the page's when none is given), otherwise Portuguese.
     */
    public static function voiceFor(string $voice, string $lang): string
    {
        if (isset(self::VOICES[$voice])) {
            return $voice;
        }

        return self::BY_LANGUAGE[strtolower(substr($lang, 0, 2))] ?? 'faber';
    }

    /**
     * The text read aloud, as the path of a WAV file, or null when it
     * cannot be read now (no service, too many readings this minute for
     * $who, or the service failed).
     *
     * @param string $who whom the limit counts against (an overlay, a creator)
     */
    public static function audio(string $who, string $text, string $voice, string $lang, float $rate): ?string
    {
        $text = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, self::MAX_TEXT);

        if ($text === '' || !self::available()) {
            return null;
        }

        $voice = self::voiceFor($voice, $lang);
        $rate  = round(max(0.5, min(2.0, $rate)), 1);
        $dir   = self::dir();
        $file  = $dir . '/' . hash('sha256', $voice . '|' . $rate . '|' . $text) . '.wav';

        if (is_file($file)) {
            @touch($file);
            return $file;
        }

        if (!self::take($dir, $who)) {
            return null;
        }

        $wav = self::read(self::VOICES[$voice]['model'], $text, $rate);

        if ($wav === null || !str_starts_with($wav, 'RIFF')) {
            return null;
        }

        $tmp = $file . '.' . bin2hex(random_bytes(4));

        if (@file_put_contents($tmp, $wav) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            ErrorLog::record('warning', 'Speech: cannot save readings in ' . $dir . ' (check that the web server owns it)');
            return null;
        }

        if (random_int(1, 50) === 1) {
            self::prune($dir);
        }

        return $file;
    }

    /** Asks the voice service to read the text; null when it does not answer with audio. */
    private static function read(string $model, string $text, float $rate): ?string
    {
        if (self::$service !== null) {
            return (self::$service)($model, $text, $rate);
        }

        $curl = curl_init(rtrim((string) Config::get('tts.url'), '/') . '/speak');
        curl_setopt_array($curl, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode(['text' => $text, 'voice' => $model, 'rate' => $rate], JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . Config::get('tts.token', '')],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 20,
        ]);
        $body   = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $type   = (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE);

        if ($body === false || $status !== 200 || !str_starts_with($type, 'audio/')) {
            ErrorLog::record('warning', 'Speech: the voice service did not read the text (status ' . $status . ')');
            return null;
        }

        return (string) $body;
    }

    /** Counts a new reading for $who in this minute; false when the minute's are used up. */
    private static function take(string $dir, string $who): bool
    {
        $file   = $dir . '/limit-' . hash('sha256', $who) . '-' . intdiv(time(), 60);
        $handle = @fopen($file, 'c+');

        if ($handle === false) {
            return true;
        }

        flock($handle, LOCK_EX);
        $count = (int) stream_get_contents($handle) + 1;
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, (string) $count);
        flock($handle, LOCK_UN);
        fclose($handle);

        return $count <= self::LIMIT;
    }

    /** Removes the readings no one asked for in a day, and the past minutes' counts. */
    private static function prune(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $file) {
            $age = time() - (int) @filemtime($file);

            if (str_contains(basename($file), 'limit-') ? $age > 120 : $age > self::KEEP) {
                @unlink($file);
            }
        }
    }

    private static function dir(): string
    {
        $dir = dirname(__DIR__) . '/tmp/speech';

        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }

        return $dir;
    }
}
