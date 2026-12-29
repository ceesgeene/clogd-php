<?php

declare(strict_types=1);

namespace Clogd\Monolog;

use Clogd\Level as ClogdLevel;
use Monolog\Level;

/**
 * Monolog's eight levels as CLOGD severities, and back.
 */
final class Severity
{
    public static function fromLevel(Level $level): int
    {
        return (match ($level) {
            Level::Debug => ClogdLevel::Debug,
            Level::Info => ClogdLevel::Info,
            Level::Notice => ClogdLevel::Notice,
            Level::Warning => ClogdLevel::Warning,
            Level::Error => ClogdLevel::Error,
            Level::Critical => ClogdLevel::Critical,
            Level::Alert => ClogdLevel::Alert,
            Level::Emergency => ClogdLevel::Emergency,
        })->value;
    }

    /** Returns the Monolog level a severity falls in; trace maps to Debug, off to Emergency. */
    public static function toLevel(int $severity): Level
    {
        return match (ClogdLevel::band($severity)) {
            ClogdLevel::Trace, ClogdLevel::Debug => Level::Debug,
            ClogdLevel::Info => Level::Info,
            ClogdLevel::Notice => Level::Notice,
            ClogdLevel::Warning => Level::Warning,
            ClogdLevel::Error => Level::Error,
            ClogdLevel::Critical => Level::Critical,
            ClogdLevel::Alert => Level::Alert,
            ClogdLevel::Emergency, ClogdLevel::Off => Level::Emergency,
        };
    }
}
