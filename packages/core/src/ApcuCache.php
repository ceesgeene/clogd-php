<?php

declare(strict_types=1);

namespace Clogd;

/**
 * APCu callbacks for CachedConfig. Without APCu (CLI without apc.enable_cli, or the extension
 * missing) they just build.
 */
final class ApcuCache
{
    /**
     * One configuration: a single entry under $key holding [fingerprint, Config], replaced when the
     * fingerprint changes. Several workers may rebuild at once after a change; they store the same
     * result.
     *
     * @param bool $onlyValid store only a Config without diagnostics
     *
     * @return \Closure(string, callable(): Config): Config
     */
    public static function single(string $key = 'clogd.config', bool $onlyValid = false): \Closure
    {
        return static function (string $fingerprint, callable $build) use ($key, $onlyValid): Config {
            if (!self::enabled()) {
                return self::call($build);
            }
            $entry = apcu_fetch($key, $found);
            if ($found && is_array($entry) && ($entry[0] ?? null) === $fingerprint && ($entry[1] ?? null) instanceof Config) {
                return $entry[1];
            }
            $config = self::call($build);
            if (!$onlyValid || $config->diagnostics() === []) {
                apcu_store($key, [$fingerprint, $config]);
            }
            return $config;
        };
    }

    /**
     * Several configurations: one entry per fingerprint under $prefix . $fingerprint, built under
     * APCu's lock; entries for old fingerprints expire after $ttl seconds.
     *
     * @return \Closure(string, callable(): Config): mixed
     */
    public static function multiple(string $prefix = 'clogd.', int $ttl = 86400): \Closure
    {
        return static fn(string $fingerprint, callable $build): mixed => self::enabled()
            ? apcu_entry($prefix . $fingerprint, static fn(): Config => self::call($build), $ttl)
            : self::call($build);
    }

    /** Runs CachedConfig's build callback, which always returns a Config. */
    private static function call(callable $build): Config
    {
        $config = $build();
        return $config instanceof Config ? $config : throw new \UnexpectedValueException('The build callback did not return a Config.');
    }

    private static function enabled(): bool
    {
        return function_exists('apcu_enabled') && apcu_enabled();
    }
}
