<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** StreamOrg's voice: which voice reads, each reading made once, a limit a minute, nothing without the service. */
final class SpeechTest extends TestCase
{
    /** @var list<array{string, string, float}> what the stand-in service was asked */
    private array $asked = [];

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        $this->asked = [];
        Speech::$service = function (string $model, string $text, float $rate): string {
            $this->asked[] = [$model, $text, $rate];
            return 'RIFF' . str_repeat("\0", 40);
        };
    }

    protected function tearDown(): void
    {
        Speech::$service = null;

        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    public function testTheVoiceIsTheOneAskedForOrTheLanguages(): void
    {
        self::assertSame('cadu', Speech::voiceFor('cadu', 'en-US'));
        self::assertSame('ljspeech', Speech::voiceFor('auto', 'en-US'));
        self::assertSame('davefx', Speech::voiceFor('', 'es-ES'));
        self::assertSame('faber', Speech::voiceFor('nobody', 'fr-FR'), 'Portuguese when the language has no voice.');
    }

    public function testATextIsReadOnceAndKept(): void
    {
        $text = 'Teste de voz ' . bin2hex(random_bytes(6));
        $this->files[] = $first = (string) Speech::audio('test:' . $text, '  ' . $text . "\n", 'auto', 'pt-BR', 1.04);
        $again = Speech::audio('test:' . $text, $text, 'faber', 'en-US', 1.0);

        self::assertFileExists($first);
        self::assertSame($first, $again, 'The same text, voice and speed is not read again.');
        self::assertSame([['pt_BR-faber-medium', $text, 1.0]], $this->asked);
    }

    public function testEachOverlayHasAMinutesLimit(): void
    {
        $who  = 'test:limit:' . bin2hex(random_bytes(6));
        $made = 0;

        for ($i = 0; $i <= Speech::LIMIT; $i++) {
            $file = Speech::audio($who, 'Leitura ' . $who . ' ' . $i, 'auto', 'pt-BR', 1.0);

            if ($file !== null) {
                $this->files[] = $file;
                $made++;
            }
        }

        self::assertSame(Speech::LIMIT, $made);
    }

    public function testNothingIsReadWithoutTheServiceOrAText(): void
    {
        self::assertNull(Speech::audio('test:x', '   ', 'auto', 'pt-BR', 1.0));

        Speech::$service = static fn (): ?string => null;
        self::assertNull(Speech::audio('test:x', 'Sem serviço ' . bin2hex(random_bytes(6)), 'auto', 'pt-BR', 1.0));
    }
}
