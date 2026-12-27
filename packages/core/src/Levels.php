<?php

declare(strict_types=1);

namespace Clogd;

use Clogd\Internal\Name;

/**
 * Level names: the canonical ones (Level) plus names an implementation declares.
 *
 * Severities are ints on the OpenTelemetry SeverityNumber scale (1-24). A record passes when its
 * severity is at least the threshold and, with a range min..max, below the ceiling of max;
 * Level::Off is above every level.
 */
final class Levels
{
    /** @var array<string, int> declared names => severity */
    private array $custom = [];

    /**
     * @param array<string, int> $custom implementation-declared names => severity 1-24
     */
    public function __construct(array $custom = [])
    {
        foreach ($custom as $name => $severity) {
            $key = Name::key((string) $name);
            if (!Name::isValid($key)) {
                throw new \InvalidArgumentException(sprintf('Level "%s" is not an ASCII name.', $name));
            }
            if (Level::fromName($key) !== null) {
                throw new \InvalidArgumentException(sprintf('Level "%s" is canonical and cannot be redefined.', $name));
            }
            if ($severity < 1 || $severity > 24) {
                throw new \InvalidArgumentException(sprintf('Level "%s" needs a severity from 1 to 24.', $name));
            }
            $this->custom[$key] = $severity;
        }
    }

    /** Returns the severity of a canonical or declared name; null when unknown. */
    public function severity(string $name): ?int
    {
        $key = Name::key($name);
        return $this->custom[$key] ?? Level::fromName($key)?->value;
    }

    /**
     * Returns the exclusive upper bound of a range that ends at $severity.
     *
     * That is the next canonical level above it, so "..warning" passes the whole warning band (13-16)
     * and "..emergency" everything up to 24.
     */
    public function ceiling(int $severity): int
    {
        foreach (Level::cases() as $level) {
            if ($level->value > $severity) {
                return $level->value;
            }
        }
        return Level::Off->value;
    }

    /** Returns the canonical name of the band a severity falls in. */
    public function name(int $severity): string
    {
        return Level::band($severity)->label();
    }
}
