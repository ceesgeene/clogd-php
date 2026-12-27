<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Unit;

use Clogd\Config;
use Clogd\ConfigBuilder;
use Clogd\ConfigException;
use Clogd\Diagnostic;
use Clogd\Level;
use Clogd\OnError;
use Clogd\Tests\Core\Conformance\VectorRecord;
use PHPUnit\Framework\TestCase;

/** What the shared vectors don't cover: lookups by name, options, defaults, the lint. */
final class ConfigTest extends TestCase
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

    public function testErrorsRefuseTheConfigurationByDefault(): void
    {
        try {
            Config::builder()->build(['LOG_STDERR' => 'warnig, !app=debug']);
            self::fail('expected a ConfigException');
        } catch (ConfigException $e) {
            self::assertSame(['E_UNKNOWN_LEVEL', 'E_INVALID_ITEM'], array_map(static fn(Diagnostic $d): string => $d->code->value, $e->diagnostics));
            self::assertStringStartsWith("The logging configuration has 2 errors:\n- E_UNKNOWN_LEVEL in LOG_STDERR", $e->getMessage());
        }
    }

    public function testAValidConfigurationIsNotRefused(): void
    {
        self::assertSame(['stderr'], Config::builder()->build(['LOG_STDERR' => 'info, app=debug'])->sinks());
    }

    public function testSinkNamesAreLookedUpByKey(): void
    {
        $config = self::config(
            ['LOG_SINKS' => 'My-Sink', 'LOG_MY_SINK' => 'error', 'LOG_MY_SINK_PATH' => '/tmp/x'],
            Config::builder()->available(['my-sink' => ['path']]),
        );
        self::assertSame(['my_sink'], $config->sinks());
        self::assertNotNull($config->filter('my-sink'));
        self::assertSame(['path' => '/tmp/x'], $config->options('MY-SINK'));
    }

    public function testOnlyDeclaredOptionsAreRead(): void
    {
        $config = self::config(
            ['LOG_STDERR_FORMAT' => 'line', 'LOG_STDERR_SECRET' => 'x'],
            Config::builder()->available(['stderr' => ['format']]),
        );
        self::assertSame(['format' => 'line'], $config->options('stderr'));
    }

    public function testTheEnvironmentBeatsDefaultsAndMergedValuesBeatTheEnvironment(): void
    {
        $env = ['LOG_SINKS' => 'stderr,dblog', 'LOG_STDERR' => 'error'];
        // a value merged in, such as from a flag
        $config = self::config([...$env, 'LOG_SINKS' => 'stderr'], Config::builder()->defaults(['STDERR' => 'debug']));
        self::assertSame(['stderr'], $config->sinks());
        self::assertFalse(self::allows($config, 'stderr', 'x', Level::Warning));
        self::assertTrue(self::allows($config, 'stderr', 'x', Level::Error));
    }

    public function testLogLevelIsTheBaseOfEverySink(): void
    {
        $config = self::config(['LOG_LEVEL' => 'notice']);
        self::assertTrue(self::allows($config, 'stderr', 'x', Level::Notice));
        self::assertFalse(self::allows($config, 'stderr', 'x', Level::Info));
    }

    public function testLogLevelTakesOneLevelName(): void
    {
        $config = self::config(['LOG_LEVEL' => 'info, php=debug']);
        self::assertSame(['E_UNKNOWN_LEVEL'], self::codes($config));
        self::assertSame(['E_UNKNOWN_LEVEL'], self::codes(self::config(['LOG_LEVEL' => 'info..warning'])));
    }

    public function testReservedSinkNamesAreSkipped(): void
    {
        $config = self::config(['LOG_SINKS' => 'stderr,level,include_x']);
        self::assertSame(['stderr'], $config->sinks());
        self::assertSame(['E_RESERVED_SINK', 'E_RESERVED_SINK'], self::codes($config));
    }

    public function testUnknownSinkIsAWarning(): void
    {
        $config = self::config(['LOG_SINKS' => 'stderr,loki'], Config::builder()->available(['stderr' => []]));
        self::assertSame(['stderr'], $config->sinks());
        self::assertSame(['W_UNKNOWN_SINK'], self::codes($config));
        self::assertFalse($config->diagnostics()[0]->isError());
    }

    public function testContextSelectsItsSinkList(): void
    {
        $env = ['LOG_SINKS' => 'stderr', 'LOG_SINKS_CLI' => 'stderr,dblog'];
        self::assertSame(['stderr', 'dblog'], self::config($env, Config::builder()->context('cli'))->sinks());
        self::assertSame(['stderr', 'dblog'], self::config($env + ['LOG_CONTEXT' => 'cli'])->sinks());
        self::assertSame(['stderr'], self::config($env, Config::builder()->context('web'))->sinks());
    }

    public function testCompactFormWithCommentsAndSections(): void
    {
        $config = self::config([
            'LOG_SINKS' => 'stderr,dblog',
            'LOG' => "# shared\n@noise: off, cron;\n*: @noise;\nstderr: info;\ndblog: error;",
        ]);
        self::assertSame([], self::codes($config));
        self::assertTrue(self::allows($config, 'stderr', 'php', Level::Info));
        self::assertFalse(self::allows($config, 'stderr', 'cron', Level::Emergency));
        self::assertFalse(self::allows($config, 'dblog', 'php', Level::Warning));
        self::assertSame(['noise'], $config->groups());
    }

    public function testASectionNeedsAKey(): void
    {
        // Not a vector: a section without a key takes no effect, so the export cannot repeat its diagnostic.
        self::assertSame(['E_SECTION_NO_KEY'], self::codes(self::config(['LOG' => 'stderr info'])));
    }

    public function testMissingSemicolonIsReported(): void
    {
        $config = self::config(['LOG' => "stderr: info\ndblog: error"]);
        self::assertContains('E_MISSING_SEPARATOR', self::codes($config));
    }

    public function testSinkThatPassesNothingIsOff(): void
    {
        $config = self::config(['LOG_SINKS' => 'stderr,dblog', 'LOG_DBLOG' => 'off']);
        self::assertTrue($config->filter('dblog')?->isOff());
        self::assertFalse($config->filter('stderr')?->isOff());
    }

    public function testLintListsUnreadVariablesOnRequestOnly(): void
    {
        $config = self::config(['LOG_STDER' => 'debug', 'LOG_CHANNEL' => 'stack', 'LOG_SINKS' => 'stderr']);
        self::assertSame([], self::codes($config));
        $lint = $config->lint(ignore: ['LOG_CHANNEL']);
        self::assertSame(['LOG_STDER'], array_map(static fn(Diagnostic $d): string => $d->variable, $lint));
        self::assertSame('W_UNKNOWN_VARIABLE', $lint[0]->code->value);
    }

    public function testANameThatStartsWithADigitIsOnlyLinted(): void
    {
        $config = Config::builder()->build(['LOG_STDERR' => 'info', 'LOG_1' => 'debug']);

        self::assertSame([], $config->diagnostics()); // loads without errors
        self::assertSame(['stderr'], $config->sinks());
        self::assertSame(['LOG_STDERR' => 'info'], $config->exportEnv()->effective());

        $lint = $config->lint();
        self::assertSame(['W_UNKNOWN_VARIABLE'], array_map(static fn(Diagnostic $d): string => $d->code->value, $lint));
        self::assertSame('LOG_1', $lint[0]->variable);
    }

    public function testABuilderIsImmutableAndLoadsManyEnvironments(): void
    {
        $base = Config::builder()->available(['stderr' => [], 'my-file' => ['path']]);
        $withSeparator = $base->separator('.');
        self::assertNotSame($base, $withSeparator);

        $env = ['LOG_SINKS' => 'my_file', 'LOG_MY_FILE' => 'warning, app=debug', 'LOG_MY_FILE_PATH' => '/tmp/x'];
        $flat = $base->build($env);
        $hierarchy = $withSeparator->build($env);
        self::assertSame(['path' => '/tmp/x'], $flat->options('my-file'));
        self::assertFalse(self::allows($flat, 'my_file', 'app.db', Level::Debug));
        self::assertTrue(self::allows($hierarchy, 'my_file', 'app.db', Level::Debug));

        $other = $base->build(['LOG_SINKS' => 'stderr']);
        self::assertSame(['stderr'], $other->sinks());
    }

    public function testFromEnvIsTheBuilderWithItsDefaults(): void
    {
        putenv('LOG_STDERR=info, app=debug');
        try {
            self::assertSame(Config::builder()->build()->exportEnv()->effective(), Config::fromEnv()->exportEnv()->effective());
            self::assertSame('info, app=debug', Config::fromEnv()->exportEnv()->effective()['LOG_STDERR']);
        } finally {
            putenv('LOG_STDERR');
        }
    }

    public function testAnInvalidSeparatorIsRefusedWhenSet(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Config::builder()->separator('a b');
    }

    private static function allows(Config $config, string $sink, string $channel, Level $level): bool
    {
        $filter = $config->filter($sink);
        return $filter !== null && !$filter->isOff() && $filter->allows(new VectorRecord($channel, $level->value));
    }

    /** @return list<string> */
    private static function codes(Config $config): array
    {
        return array_map(static fn(Diagnostic $d): string => $d->code->value, $config->diagnostics());
    }
}
