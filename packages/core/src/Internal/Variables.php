<?php

declare(strict_types=1);

namespace Clogd\Internal;

/**
 * The variables of one load, by name without prefix and uppercase.
 *
 * '' is the single variable (LOG). Sources per name: environment > implementation defaults. An
 * empty value unsets a variable, except for an include or exclude variable, where it disables a
 * pattern. Every read is recorded, so the lint can list the variables that nothing read.
 *
 * @internal
 */
final class Variables
{
    public readonly string $prefix;

    /** The single variable: the prefix without its "_". */
    public readonly string $compact;

    /** @var array<string, string> name => winning value */
    private array $values = [];

    /** @var array<string, true> full names that have an implementation default */
    private array $defaulted = [];

    /** @var list<string> names that came from the environment */
    private array $fromEnv;

    /** @var array<string, true> */
    private array $read = [];

    /**
     * @param array<string, string> $defaults names without prefix, '' = the single variable
     * @param array<array-key, string> $env the environment, names with prefix
     */
    public function __construct(
        string $prefix,
        #[\SensitiveParameter]
        array $defaults,
        #[\SensitiveParameter]
        array $env,
    ) {
        $this->prefix = strtoupper($prefix);
        $this->compact = rtrim($this->prefix, '_');

        $fromEnv = [];
        foreach ($env as $key => $value) {
            $key = strtoupper((string) $key);
            if ($key === $this->compact) {
                $fromEnv[''] = (string) $value;
            } elseif (str_starts_with($key, $this->prefix)) {
                $fromEnv[substr($key, strlen($this->prefix))] = (string) $value;
            }
        }
        // PHP turns a key such as '1' (from LOG_1) into an int; display() takes a string.
        $this->fromEnv = array_map('strval', array_keys($fromEnv));

        $defaults = self::set($defaults);
        $this->values = array_replace($defaults, self::set($fromEnv));
        foreach (array_keys($defaults) as $name) {
            $this->defaulted[$this->display((string) $name)] = true;
        }
    }

    /**
     * Returns the values that count, by uppercase name.
     *
     * An empty value is unset, except for an include or exclude variable.
     *
     * @param array<array-key, string> $source
     *
     * @return array<string, string>
     */
    private static function set(array $source): array
    {
        $set = [];
        foreach ($source as $name => $value) {
            $name = strtoupper((string) $name);
            if ($value !== '' || preg_match('/(^|_)(INCLUDE|EXCLUDE)(_|$)/', $name) === 1) {
                $set[$name] = (string) $value;
            }
        }
        return $set;
    }

    /** Returns the full name: "STDERR" => "LOG_STDERR", '' => "LOG". */
    public function display(string $name): string
    {
        return $name === '' ? $this->compact : $this->prefix . $name;
    }

    public function get(string $name): ?string
    {
        $this->read[$name] = true;
        return $this->values[$name] ?? null;
    }

    /** @return array<string, string> the variables whose name starts with $start, by name */
    public function withPrefix(string $start): array
    {
        $found = [];
        foreach ($this->values as $name => $value) {
            $name = (string) $name;
            if (str_starts_with($name, $start)) {
                $this->read[$name] = true;
                $found[$name] = $value;
            }
        }
        ksort($found);
        return $found;
    }

    /** @return list<string> full names from the environment that nothing read, sorted */
    public function unread(): array
    {
        $unread = array_map($this->display(...), array_values(array_diff($this->fromEnv, array_keys($this->read))));
        sort($unread);
        return $unread;
    }

    /**
     * Returns the variables that took effect, by full name.
     *
     * Those are the names that were read and are set, with their winning value. Empty pattern
     * variables stay; unset names are left out.
     *
     * @return array<string, string>
     */
    public function effective(): array
    {
        $effective = [];
        foreach (array_intersect_key($this->values, $this->read) as $name => $value) {
            $effective[$this->display((string) $name)] = $value;
        }
        ksort($effective);
        return $effective;
    }

    /** @return array<string, true> full names that have an implementation default */
    public function defaulted(): array
    {
        return $this->defaulted;
    }
}
