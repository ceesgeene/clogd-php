<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Unit;

use Clogd\Config;
use Clogd\ConfigBuilder;
use Clogd\Diagnostic;
use Clogd\Extension\Condition;
use Clogd\Extension\Diagnostics;
use Clogd\Extension\FieldsExtension;
use Clogd\Extension\PatternsExtension;
use Clogd\Extension\SpansExtension;
use Clogd\Extensions;
use Clogd\Level;
use Clogd\OnError;
use Clogd\Profile;
use Clogd\Record;
use Clogd\Tests\Core\Conformance\VectorRecord;
use PHPUnit\Framework\TestCase;

/** clogd/core alone: every profile's syntax is E_UNSUPPORTED; dropped rules, and sinks not built. */
final class UnsupportedTest extends TestCase
{
    /**
     * Builds with OnError::Block: these tests check diagnostics and which sinks are built.
     *
     * @param array<string, string> $env
     */
    private static function config(array $env = [], ?ConfigBuilder $builder = null): Config
    {
        return ($builder ?? Config::builder())->onError(OnError::Block)->build($env);
    }

    public function testNoneIsCoreOnly(): void
    {
        self::assertSame([Profile::Core], Extensions::none()->profiles());
    }

    public function testSpansNeedsFields(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Extensions(spans: new class implements SpansExtension {
            public function span(string $name, array $inner): Condition
            {
                throw new \LogicException();
            }

            public function lookup(Record $record, \Closure $own): \Closure
            {
                return $own;
            }
        });
    }

    public function testPatternsWithoutFields(): void
    {
        $patterns = new class implements PatternsExtension {
            public function patterns(string $text, string $variable, Diagnostics $d): ?array
            {
                return null;
            }

            public function template(string $regex, bool $negate, string $variable, Diagnostics $d): ?Condition
            {
                return null;
            }
        };
        self::assertSame([Profile::Core, Profile::Patterns], (new Extensions(patterns: $patterns))->profiles());
    }

    public function testExtensionsAreTheProfiles(): void
    {
        $fields = new class implements FieldsExtension {
            public function filter(string $text, string $variable, Diagnostics $d): ?Condition
            {
                return null;
            }
        };
        self::assertSame([Profile::Core, Profile::Fields], (new Extensions($fields))->profiles());
    }

    public function testFieldRuleIsDroppedAndVetoStopsTheSink(): void
    {
        $config = self::config([
            'LOG_SINKS' => 'stderr,dblog',
            'LOG_STDERR' => 'warning, app=info, app{uid=1}=debug',
            'LOG_DBLOG' => 'info, !{uid=1}',
        ]);
        self::assertSame(['stderr'], $config->sinks());
        self::assertNull($config->filter('dblog'));
        self::assertSame(['E_UNSUPPORTED', 'E_UNSUPPORTED'], self::codes($config));
        self::assertTrue(self::allows($config, 'app', Level::Info));
        self::assertFalse(self::allows($config, 'app', Level::Debug));
    }

    public function testDirectivePatternIsDroppedButPatternItemsAndTheSuffixStopTheSink(): void
    {
        $rule = self::config(['LOG_STDERR' => 'info, php~"^Deprecated"=off']);
        self::assertSame(['stderr'], $rule->sinks());
        self::assertSame(['E_UNSUPPORTED'], self::codes($rule));
        self::assertTrue(self::allows($rule, 'php', Level::Info));

        self::assertSame([], self::config(['LOG_STDERR' => 'info, !~"^Deprecated"'])->sinks());
        self::assertSame([], self::config(['LOG_STDERR' => 'info/^GET'])->sinks());
    }

    public function testIncludeAndExcludeVariablesStopSinks(): void
    {
        $sink = self::config(['LOG_SINKS' => 'stderr,dblog', 'LOG_DBLOG_EXCLUDE' => '^Health']);
        self::assertSame(['stderr'], $sink->sinks());
        self::assertSame(['E_UNSUPPORTED'], self::codes($sink));

        self::assertSame([], self::config(['LOG_SINKS' => 'stderr,dblog', 'LOG_EXCLUDE' => '^Health'])->sinks());

        $disabled = self::config(['LOG_EXCLUDE' => '']);
        self::assertSame(['stderr'], $disabled->sinks());
        self::assertSame([], self::codes($disabled));
    }

    public function testPatternItemInAGroupStopsEverySinkThatUsesIt(): void
    {
        $config = self::config([
            'LOG_SINKS' => 'stderr,dblog',
            'LOG_GROUP_NOISE' => '!~"^Health"',
            'LOG_STDERR' => 'info, @noise',
            'LOG_DBLOG' => 'info',
        ]);
        self::assertSame(['dblog'], $config->sinks());
        self::assertSame(['E_UNSUPPORTED'], self::codes($config));
    }

    private static function allows(Config $config, string $channel, Level $level): bool
    {
        $filter = $config->filter('stderr');
        return $filter !== null && !$filter->isOff() && $filter->allows(new VectorRecord($channel, $level->value));
    }

    /** @return list<string> */
    private static function codes(Config $config): array
    {
        return array_map(static fn(Diagnostic $d): string => $d->code->value, $config->diagnostics());
    }
}
