<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Unit;

use Clogd\Internal\Name;
use Clogd\Level;
use Clogd\Levels;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NameAndLevelTest extends TestCase
{
    public function testKeyIsLowercaseWithUnderscores(): void
    {
        self::assertSame('my_sink', Name::key(' My-Sink '));
        self::assertSame(Name::key('my_sink'), Name::key('MY-SINK'));
    }

    /** @return array<string, array{string, bool}> */
    public static function names(): array
    {
        return [
            'letters' => ['stderr', true],
            'digits after the first letter' => ['loki2', true],
            'single separators' => ['audit_db_2', true],
            'leading digit' => ['2loki', false],
            'trailing separator' => ['audit_', false],
            'double separator' => ['audit__db', false],
            'non-ASCII' => ['für', false],
            'empty' => ['', false],
        ];
    }

    #[DataProvider('names')]
    public function testIsValid(string $key, bool $expected): void
    {
        self::assertSame($expected, Name::isValid($key));
    }

    /** @return array<string, array{string, ?Level}> */
    public static function levelNames(): array
    {
        return [
            'canonical' => ['warning', Level::Warning],
            'alias' => ['warn', Level::Warning],
            'any case' => ['ERR', Level::Error],
            'all' => ['all', Level::Trace],
            'fatal' => ['fatal', Level::Emergency],
            'none' => ['none', Level::Off],
            'unknown' => ['loud', null],
        ];
    }

    #[DataProvider('levelNames')]
    public function testFromName(string $name, ?Level $expected): void
    {
        self::assertSame($expected, Level::fromName($name));
    }

    public function testBand(): void
    {
        self::assertSame(Level::Warning, Level::band(14));
        self::assertSame(Level::Off, Level::band(30));
        self::assertSame(Level::Trace, Level::band(0));
        self::assertSame(Level::Notice, Level::band(10));
        self::assertSame(Level::Critical, Level::band(18));
        self::assertSame(Level::Alert, Level::band(20));
        self::assertSame(Level::Emergency, Level::band(24));
    }

    public function testCeilingIsTheNextCanonicalLevel(): void
    {
        $levels = new Levels(['fine' => 7]);
        self::assertSame(Level::Error->value, $levels->ceiling(Level::Warning->value));
        self::assertSame(Level::Info->value, $levels->ceiling(7));
        self::assertSame(Level::Off->value, $levels->ceiling(Level::Emergency->value));
    }

    public function testDeclaredLevels(): void
    {
        $levels = new Levels(['fine' => 7]);
        self::assertSame(7, $levels->severity('fine'));
        self::assertSame(Level::Warning->value, $levels->severity('warn'));
        self::assertNull($levels->severity('finest'));
        self::assertSame('warning', $levels->name(Level::Warning->value));
    }
}
