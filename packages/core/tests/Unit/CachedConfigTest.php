<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Unit;

use Clogd\ApcuCache;
use Clogd\CachedConfig;
use Clogd\Config;
use Clogd\ConfigBuilder;
use Clogd\Levels;
use Clogd\OnError;
use Clogd\Tests\Core\Conformance\VectorRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CachedConfigTest extends TestCase
{
    private const ENV = ['LOG_STDERR' => 'info,db=debug'];

    public function testTheSameInputsGiveTheSameFingerprint(): void
    {
        self::assertSame(Config::builder()->fingerprint(self::ENV), Config::builder()->fingerprint(self::ENV));
    }

    /** @return array<string, array{\Closure(ConfigBuilder): ConfigBuilder}> */
    public static function settings(): array
    {
        return [
            'prefix' => [static fn(ConfigBuilder $b): ConfigBuilder => $b->prefix('APP_LOG_')],
            'defaults' => [static fn(ConfigBuilder $b): ConfigBuilder => $b->defaults(['STDERR' => 'warn'])],
            'available' => [static fn(ConfigBuilder $b): ConfigBuilder => $b->available(['stderr' => []])],
            'context' => [static fn(ConfigBuilder $b): ConfigBuilder => $b->context('web')],
            'levels' => [static fn(ConfigBuilder $b): ConfigBuilder => $b->levels(new Levels(['audit' => 10]))],
            'onError' => [static fn(ConfigBuilder $b): ConfigBuilder => $b->onError(OnError::Drop)],
            'separator' => [static fn(ConfigBuilder $b): ConfigBuilder => $b->separator('.')],
        ];
    }

    /** @param \Closure(ConfigBuilder): ConfigBuilder $change */
    #[DataProvider('settings')]
    public function testEverySettingChangesTheFingerprint(\Closure $change): void
    {
        $builder = Config::builder();
        self::assertNotSame($builder->fingerprint(self::ENV), $change($builder)->fingerprint(self::ENV));
    }

    public function testOnlyTheVariablesWithThePrefixCount(): void
    {
        $builder = Config::builder();
        $fingerprint = $builder->fingerprint(self::ENV);

        self::assertSame($fingerprint, $builder->fingerprint([...self::ENV, 'PATH' => '/bin', 'LOGGER' => 'x']));
        self::assertNotSame($fingerprint, $builder->fingerprint([...self::ENV, 'LOG_STDERR' => 'debug']));
        self::assertNotSame($fingerprint, $builder->fingerprint([...self::ENV, 'LOG' => 'web: stderr=debug']));
        self::assertSame($fingerprint, $builder->fingerprint(['log_stderr' => 'info,db=debug']), 'names are case-insensitive');
    }

    public function testAHitSkipsTheBuild(): void
    {
        $store = [];
        $builds = 0;
        $cache = static function (string $fingerprint, callable $build) use (&$store, &$builds): Config {
            if (!isset($store[$fingerprint])) {
                $builds++;
                $store[$fingerprint] = $build();
            }
            return $store[$fingerprint];
        };

        $first = CachedConfig::build(Config::builder(), $cache, self::ENV);
        $second = CachedConfig::build(Config::builder(), $cache, self::ENV);
        CachedConfig::build(Config::builder(), $cache, [...self::ENV, 'LOG_STDERR' => 'debug']);

        self::assertSame($first, $second);
        self::assertSame(2, $builds);
    }

    public function testABrokenCacheStillBuilds(): void
    {
        $config = CachedConfig::build(Config::builder(), static fn(string $f, callable $b): string => 'garbage', self::ENV);

        self::assertSame(['stderr'], $config->sinks());
    }

    public function testASerializedConfigDecidesTheSame(): void
    {
        $config = Config::builder()->separator('.')->build(self::ENV);
        $copy = unserialize(serialize($config));
        self::assertInstanceOf(Config::class, $copy);

        foreach (['app' => 9, 'db.query' => 5, 'db' => 1, 'other' => 9] as $channel => $severity) {
            $record = new VectorRecord($channel, $severity);
            self::assertSame($config->filter('stderr')?->allows($record), $copy->filter('stderr')?->allows($record), $channel);
        }
    }

    public function testAUsedFilterLeavesItsChannelCacheOut(): void
    {
        $filter = Config::builder()->build(self::ENV)->filter('stderr');
        self::assertNotNull($filter);
        $before = serialize($filter);
        for ($i = 0; $i < 50; $i++) {
            $filter->mayAllow(9, "channel$i");
        }

        self::assertSame($before, serialize($filter));
    }

    public function testApcuCacheBuildsWithoutApcu(): void
    {
        if (function_exists('apcu_enabled') && apcu_enabled()) {
            self::markTestSkipped('APCu is enabled here');
        }

        self::assertSame(['stderr'], CachedConfig::build(Config::builder(), ApcuCache::single(), self::ENV)->sinks());
        self::assertSame(['stderr'], CachedConfig::build(Config::builder(), ApcuCache::multiple(), self::ENV)->sinks());
    }
}
