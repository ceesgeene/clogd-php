<?php

declare(strict_types=1);

namespace Clogd\Monolog;

use Clogd\Extension\Glob;
use Clogd\SinkOption;
use Monolog\Handler\HandlerInterface;

/**
 * Sink names mapped to lazy factories and the options each one declares.
 *
 * Only declared options are read (LOG_<SINK>_<OPTION>); the factory gets them with lowercase names
 * and may return null when the sink is unavailable, such as a missing DSN. Declare an option with
 * SinkOption::secret() when its value must never show in dumps or redacted exports.
 *
 * A name with * or ? registers a family, such as 'file_*': every active sink it matches uses its
 * factory and options, so the environment can add sinks of one kind (LOG_SINKS=file_errors,file_audit).
 * A sink's own entry wins, then the first family that matches it, in the order added.
 */
final class SinkRegistry
{
    /** @var array<string, \Closure(array<string, string>): ?HandlerInterface> */
    private array $factories = [];

    /** @var array<string, list<string|SinkOption>> */
    private array $options = [];

    /**
     * @param callable(array<string, string>): ?HandlerInterface $factory
     * @param list<string|SinkOption> $options the options the sink reads, e.g. ['format', SinkOption::secret('dsn')]
     */
    public function add(string $name, callable $factory, array $options = []): self
    {
        $key = self::key($name);
        $this->factories[$key] = $factory(...);
        $this->options[$key] = $options;
        return $this;
    }

    public function has(string $name): bool
    {
        return $this->entry($name) !== null;
    }

    /** @return array<string, list<string|SinkOption>> sink => declared options, for ConfigBuilder::available() */
    public function available(): array
    {
        return $this->options;
    }

    /** @param array<string, string> $options */
    public function create(string $name, #[\SensitiveParameter] array $options): ?HandlerInterface
    {
        $entry = $this->entry($name);
        return $entry === null ? null : $this->factories[$entry]($options);
    }

    /**
     * Returns the registered name that serves a sink: its own, else the first family that matches it.
     */
    private function entry(string $name): ?string
    {
        $key = self::key($name);
        if (isset($this->factories[$key])) {
            return $key;
        }
        foreach (array_keys($this->factories) as $entry) {
            if (Glob::isGlob($entry) && Glob::matches($entry, $key)) {
                return $entry;
            }
        }
        return null;
    }

    /** Returns a sink name by the core's rule: "My-Sink" and "my_sink" are one sink. */
    private static function key(string $name): string
    {
        return strtolower(str_replace('-', '_', trim($name)));
    }
}
