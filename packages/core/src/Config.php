<?php

declare(strict_types=1);

namespace Clogd;

use Clogd\Extension\Diagnostics;
use Clogd\Extension\Glob;
use Clogd\Internal\Name;

/** A loaded configuration: the active sinks, a Filter per sink, and what was read. Build one with Config::builder(). */
final class Config
{
    /**
     * The version of what a built Config holds. Raised whenever a release would build a different
     * Config from the same settings and variables, so a cached one from an older release is never
     * reused (see ConfigBuilder::fingerprint()).
     */
    public const VERSION = 1;

    /**
     * @param list<string> $sinks
     * @param array<string, list<array{variable: string, directive: string}>> $directives sink => its directives
     * @param array<string, Filter> $filters
     * @param array<string, array<string, string>> $options
     * @param list<string> $unread variables under the prefix that nothing read
     * @param array<string, list<array{variable: string, directive: string}>> $groupDirectives
     * @param array<string, array<string, true>> $secretOptions sink => its secret options, lowercase
     *
     * @internal built by ConfigBuilder::build()
     */
    public function __construct(
        private readonly ?string $context,
        private readonly array $sinks,
        private readonly array $directives,
        private readonly array $filters,
        private readonly array $options,
        private readonly array $unread,
        private readonly Diagnostics $diagnostics,
        private readonly array $groupDirectives,     // referenced group => its directives
        private readonly EnvExport $export,
        private readonly array $secretOptions = [],
    ) {}

    public static function builder(): ConfigBuilder
    {
        return ConfigBuilder::create();
    }

    /**
     * Loads the configuration from the process environment, with every setting at its default.
     *
     * The same as Config::builder()->build(): no defaults, any sink, Core only, and errors throw. For
     * any other setting, use the builder.
     *
     * @throws ConfigException when there is an E_ diagnostic
     */
    public static function fromEnv(): self
    {
        return self::builder()->build();
    }

    public function context(): ?string
    {
        return $this->context;
    }

    /** @return list<string> active sinks, including ones whose filter isOff() */
    public function sinks(): array
    {
        return $this->sinks;
    }

    public function filter(string $sink): ?Filter
    {
        return $this->filters[Name::key($sink)] ?? null;
    }

    /** @return array<string, string> declared option => value, lowercase names */
    public function options(string $sink): array
    {
        return $this->options[Name::key($sink)] ?? [];
    }

    /**
     * Returns a sink's directives, in order, each with the variable it came from.
     *
     * Each can be parsed on its own; a group reference stays a reference.
     *
     * @return list<array{variable: string, directive: string}>
     */
    public function effective(string $sink): array
    {
        return $this->directives[Name::key($sink)] ?? [];
    }

    /** @return list<string> groups referenced by active sinks, directly or through other groups */
    public function groups(): array
    {
        return array_keys($this->groupDirectives);
    }

    /** @return list<array{variable: string, directive: string}> a group's directives, in order */
    public function group(string $name): array
    {
        return $this->groupDirectives[Name::key($name)] ?? [];
    }

    /** @return list<Diagnostic> */
    public function diagnostics(): array
    {
        return $this->diagnostics->all();
    }

    /**
     * Returns the configuration written back out as variables: as given, expanded, or compact.
     *
     * Each form, loaded with the same settings and defaults, builds the same configuration.
     */
    public function exportEnv(): EnvExport
    {
        return $this->export;
    }

    /**
     * Lints the configuration, on request: the result is never part of diagnostics().
     *
     * It lists what profiles found while parsing (such as W_NONPORTABLE_REGEX), then environment
     * variables under the prefix that nothing read, as W_UNKNOWN_VARIABLE. Globs in $ignore skip
     * names that belong to other tools.
     *
     * @param list<string> $ignore full names, globs allowed, e.g. ['LOG_CHANNEL', 'LOG_SLACK_*']
     *
     * @return list<Diagnostic>
     */
    public function lint(array $ignore = []): array
    {
        $d = new Diagnostics();
        $found = $this->diagnostics->linted();
        foreach ($this->unread as $name) {
            foreach ($ignore as $glob) {
                if (Glob::matches(strtoupper($glob), $name)) {
                    continue 2;
                }
            }
            $d->add(DiagnosticCode::UnknownVariable, $name, '', 'Nothing reads this variable.');
        }
        return [...$found, ...$d->all()];
    }

    /**
     * Shows the configuration in var_dump() and print_r(), with the values of secret options masked.
     *
     * @return array<array-key, mixed>
     */
    public function __debugInfo(): array
    {
        $options = $this->options;
        foreach ($this->secretOptions as $sink => $names) {
            foreach (array_keys($names) as $name) {
                if (isset($options[$sink][$name])) {
                    $options[$sink][$name] = EnvExport::REDACTED;
                }
            }
        }
        $info = get_object_vars($this);
        $info['options'] = $options;
        return $info;
    }

    public static function envName(string $name): string
    {
        return strtoupper(str_replace('-', '_', $name));
    }
}
