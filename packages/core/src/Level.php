<?php

declare(strict_types=1);

namespace Clogd;

use Clogd\Internal\Name;

/**
 * The canonical levels: the lowest severity of each band on the OpenTelemetry scale.
 *
 * Severities themselves stay ints, because records and declared levels use the whole scale
 * (1-24), including the steps between these bands. The numbers follow the syslog column of
 * OpenTelemetry's example mappings (Logs Data Model, Appendix B).
 */
enum Level: int
{
    case Trace = 1;
    case Debug = 5;
    case Info = 9;
    case Notice = 10;
    case Warning = 13;
    case Error = 17;
    case Critical = 18;
    case Alert = 19;
    case Emergency = 21; // FATAL; 22-24 are in its band too
    case Off = 25; // above every level: passes nothing

    /**
     * Returns the level of a canonical name or alias, in any case, with "-" or "_".
     *
     * The aliases are all, warn, err, crit, fatal, emerg and none.
     */
    public static function fromName(string $name): ?self
    {
        return match (Name::key($name)) {
            'trace', 'all' => self::Trace,
            'debug' => self::Debug,
            'info' => self::Info,
            'notice' => self::Notice,
            'warning', 'warn' => self::Warning,
            'error', 'err' => self::Error,
            'critical', 'crit' => self::Critical,
            'alert' => self::Alert,
            'emergency', 'emerg', 'fatal' => self::Emergency,
            'off', 'none' => self::Off,
            default => null,
        };
    }

    /**
     * Returns the band a severity falls in: 14 is Warning, 25 and above is Off, below 1 is Trace.
     */
    public static function band(int $severity): self
    {
        $band = self::Trace;
        foreach (self::cases() as $level) {
            if ($severity >= $level->value) {
                $band = $level;
            }
        }
        return $band;
    }

    /** Returns the canonical name, e.g. "warning". */
    public function label(): string
    {
        return strtolower($this->name);
    }
}
