<?php

declare(strict_types=1);

namespace Clogd\PsrLog;

use Clogd\Config;
use Clogd\Filter;
use Psr\Log\LoggerInterface;

/**
 * PSR-3 loggers per channel over a configuration's sinks.
 *
 * Each sink gets an inner PSR-3 logger, given ready or built from the sink's options
 * (LOG_<SINK>_<OPTION>). Only active sinks that pass something are used, and a factory runs only
 * for those.
 */
final class Loggers
{
    /** @var array<string, ClogdLogger> */
    private array $channels = [];

    /** @param list<array{Filter, LoggerInterface}> $sinks */
    private function __construct(private readonly array $sinks) {}

    /**
     * @param array<string, LoggerInterface|\Closure(array<string, string>): ?LoggerInterface> $sinks
     *        sink name => its logger, or a factory that gets the sink's options; a factory may return
     *        null to leave the sink out
     */
    public static function build(Config $config, array $sinks): self
    {
        $built = [];
        foreach ($config->sinks() as $name) {
            $filter = $config->filter($name);
            $logger = $sinks[$name] ?? null;
            if ($filter === null || $filter->isOff() || $logger === null) {
                continue;
            }
            if ($logger instanceof \Closure) {
                $logger = $logger($config->options($name));
            }
            if ($logger !== null) {
                $built[] = [$filter, $logger];
            }
        }
        return new self($built);
    }

    /** Returns the logger for one channel; one instance per channel. */
    public function channel(string $name): LoggerInterface
    {
        return $this->channels[$name] ??= new ClogdLogger(
            $name,
            array_map(static fn(array $sink): array => [$sink[0]->channel($name), $sink[1]], $this->sinks),
        );
    }
}
