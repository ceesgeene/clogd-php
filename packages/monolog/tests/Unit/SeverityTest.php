<?php

declare(strict_types=1);

namespace Clogd\Tests\Monolog\Unit;

use Clogd\Level as ClogdLevel;
use Clogd\Monolog\Severity;
use Monolog\Level;
use PHPUnit\Framework\TestCase;

final class SeverityTest extends TestCase
{
    public function testEveryMonologLevelHasTheSeverityOfItsName(): void
    {
        foreach (Level::cases() as $level) {
            self::assertSame(ClogdLevel::fromName($level->getName())?->value, Severity::fromLevel($level), $level->getName());
        }
    }

    public function testEveryMonologLevelComesBack(): void
    {
        foreach (Level::cases() as $level) {
            self::assertSame($level, Severity::toLevel(Severity::fromLevel($level)), $level->getName());
        }
    }

    public function testSeveritiesBetweenBandsAndOutsideMonologFallInTheirBand(): void
    {
        self::assertSame(Level::Debug, Severity::toLevel(ClogdLevel::Trace->value));
        self::assertSame(Level::Warning, Severity::toLevel(14));
        self::assertSame(Level::Emergency, Severity::toLevel(24));
        self::assertSame(Level::Emergency, Severity::toLevel(ClogdLevel::Off->value));
    }
}
