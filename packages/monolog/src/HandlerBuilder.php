<?php

declare(strict_types=1);

namespace Clogd\Monolog;

use Clogd\Config;
use Clogd\ConfigBuilder;
use Clogd\Record;
use Clogd\Spans\RecordWithSpansField;
use Monolog\Handler\HandlerInterface;
use Monolog\Handler\WhatFailureGroupHandler;
use Monolog\LogRecord;

/** Turns a Config into one Monolog handler, with the registry's sinks as the available ones. */
final class HandlerBuilder
{
    /** @var list<string> factory failures from the last build */
    private array $errors = [];

    public function __construct(private readonly SinkRegistry $sinks) {}

    /**
     * Returns the core's builder with the registry's sinks as the available ones.
     *
     * Set the rest, then build():
     *
     *     $config = $handlers->config()->defaults([...])->context(Context::fromSapi())->build();
     *
     * build() throws a ConfigException when the configuration has an error, unless onError() says otherwise.
     */
    public function config(): ConfigBuilder
    {
        return Config::builder()->available($this->sinks->available());
    }

    /**
     * Returns a $toRecord for build() that reads spans from a record field, e.g. 'extra.spans'.
     *
     * Needs clogd/extended and the Spans profile in the configuration's extensions.
     *
     * @return \Closure(LogRecord): Record
     */
    public static function spansField(string $path): \Closure
    {
        return static fn(LogRecord $record): Record => new RecordWithSpansField(new MonologRecord($record), $path);
    }

    /**
     * Builds one handler for all active sinks.
     *
     * A sink whose filter passes nothing is not built; a factory that throws is skipped and recorded
     * in errors().
     *
     * @param (\Closure(LogRecord): Record)|null $toRecord how a LogRecord becomes a CLOGD record,
     *        passed to every ClogdHandler; default MonologRecord
     */
    public function build(Config $config, ?\Closure $toRecord = null): HandlerInterface
    {
        $this->errors = [];
        $handlers = [];

        foreach ($config->sinks() as $name) {
            $filter = $config->filter($name);
            if ($filter === null || $filter->isOff() || !$this->sinks->has($name)) {
                continue;
            }
            try {
                $inner = $this->sinks->create($name, $config->options($name));
            } catch (\Throwable $e) {
                $this->errors[] = sprintf('Sink "%s" failed to build: %s', $name, $e->getMessage());
                continue;
            }
            if ($inner !== null) {
                $handlers[] = new ClogdHandler($inner, $filter, $toRecord);
            }
        }

        // An empty group returns false from isHandling(), so Monolog skips processors.
        return new WhatFailureGroupHandler($handlers);
    }

    /** @return list<string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
