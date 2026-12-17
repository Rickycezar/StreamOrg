<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * No two functions of a script's outermost level share a name: the later
 * one silently replaces the earlier everywhere in the file (as a second
 * setBusy once did, leaving the loading cover on after a button's work).
 */
final class ScriptFunctionNamesTest extends TestCase
{
    public function testOutermostFunctionNamesAreUnique(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/public/assets/*.js') ?: [];
        self::assertNotEmpty($files);

        foreach ($files as $file) {
            preg_match_all('/^([ \t]*)(?:async[ \t]+)?function[ \t]+([A-Za-z0-9_$]+)[ \t]*\(/m', (string) file_get_contents($file), $found, PREG_SET_ORDER);

            if ($found === []) {
                continue;
            }

            $outer = min(array_map(static fn (array $m): int => strlen($m[1]), $found));
            $names = array_map(static fn (array $m): string => $m[2], array_filter($found, static fn (array $m): bool => strlen($m[1]) === $outer));
            $twice = array_keys(array_filter(array_count_values($names), static fn (int $n): bool => $n > 1));

            self::assertSame([], $twice, basename($file) . ' declares these functions more than once: ' . implode(', ', $twice));
        }
    }
}
