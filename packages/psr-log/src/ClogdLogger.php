<?php

declare(strict_types=1);

namespace Clogd\PsrLog;

use Clogd\ChannelFilter;
use Clogd\Level;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;

/**
 * The PSR-3 logger for one channel: each call goes to the inner logger of every sink that allows it.
 *
 * Loggers::channel() creates it. Each sink is asked through its ChannelFilter, so a call skips
 * looking the channel up, and builds no record when the levels decide alone.
 */
final class ClogdLogger implements LoggerInterface
{
    use LoggerTrait;

    /** @param list<array{ChannelFilter, LoggerInterface}> $sinks */
    public function __construct(
        public readonly string $channel,
        private readonly array $sinks,
    ) {}

    /**
     * @param mixed $level a PSR-3 level, or any CLOGD level name
     * @param array<mixed> $context
     *
     * @throws InvalidArgumentException for a level CLOGD does not know
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $severity = self::severity($level);
        $record = null;
        foreach ($this->sinks as [$filter, $logger]) {
            if (!$filter->mayAllow($severity)) {
                continue;
            }
            if ($filter->needsRecord()) {
                $record ??= new PsrRecord($this->channel, $severity, (string) $message, $context);
                if (!$filter->allows($record)) {
                    continue;
                }
            }
            $logger->log($level, $message, $context);
        }
    }

    /** Returns the severity of a PSR-3 level, or of any CLOGD level name. */
    public static function severity(mixed $level): int
    {
        $name = is_string($level) || $level instanceof \Stringable ? (string) $level : null;
        $found = $name === null ? null : Level::fromName($name);
        if ($found === null || $found === Level::Off) {
            throw new InvalidArgumentException(sprintf('Unknown log level %s.', $name === null ? get_debug_type($level) : '"' . $name . '"'));
        }
        return $found->value;
    }
}
