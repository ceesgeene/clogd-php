<?php

declare(strict_types=1);

namespace Clogd;

/**
 * ConfigBuilder::build() through a cache the caller provides.
 *
 * A request then reads the variables and hashes them, and skips parsing when the cache holds a
 * Config for the same fingerprint. Worth it under PHP-FPM with large configurations; a
 * long-running process builds once anyway.
 */
final class CachedConfig
{
    /**
     * @param callable(string, callable(): Config): mixed $cache gets the fingerprint and a build
     *        callback; returns the Config cached for that fingerprint, or calls the callback and
     *        stores its result. The fingerprint is a bare sha1: the cache names its own entries.
     * @param array<string, string>|null $env the variables; null = getenv()
     *
     * @throws ConfigException as ConfigBuilder::build(), when the configuration is refused
     */
    public static function build(ConfigBuilder $builder, callable $cache, #[\SensitiveParameter] ?array $env = null): Config
    {
        $env ??= getenv(); // read once: the fingerprint and the build see the same variables
        $build = static fn(): Config => $builder->build($env);

        $config = $cache($builder->fingerprint($env), $build);

        return $config instanceof Config ? $config : $build(); // a broken cache never breaks logging
    }
}
