<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Conformance;

use Clogd\Config;
use Clogd\ConfigException;
use Clogd\Diagnostic;
use Clogd\Extensions;
use Clogd\Levels;
use Clogd\OnError;
use Clogd\Profile;
use Clogd\Record;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs every shared vector a package can run.
 *
 * It checks diagnostics, active sinks, effective directives and record cases, then the same after
 * loading each form of Config::exportEnv(): effective, expanded and compact. Each package says
 * which profiles it implements and how to build them. A vector runs with its on_error mode,
 * "throw" when absent: then a vector with an error expects the configuration to be refused, with
 * exactly its diagnostics.
 */
abstract class VectorTestCase extends TestCase
{
    /** @return list<Profile> */
    abstract protected static function implemented(): array;

    /**
     * @param list<Profile> $profiles
     * @param array<string, mixed> $vector the vector, for settings an implementation needs
     */
    abstract protected static function extensions(array $profiles, array $vector): Extensions;

    /**
     * @param array<string, mixed> $vector
     * @param array<string, mixed> $case
     * @param array<string, mixed> $fields the case's fields
     */
    protected static function record(array $vector, array $case, int $severity, array $fields): Record
    {
        return new VectorRecord((string) $case['channel'], $severity, $fields, (string) ($case['message'] ?? ''), $case['template'] ?? null);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function vectors(): array
    {
        return Vectors::all();
    }

    /** @param array<string, mixed> $vector */
    #[DataProvider('vectors')]
    public function testVector(array $vector): void
    {
        [$config, $codes] = $this->build($vector, $vector['env']);

        if (array_key_exists('diagnostics', $vector)) {
            self::assertSame($vector['diagnostics'], $codes, 'diagnostics');
        }
        if ($config === null) {
            self::assertFalse(isset($vector['sinks']) || isset($vector['effective']) || isset($vector['cases']), 'a refused configuration has no sinks or cases');
            return;
        }
        if (isset($vector['sinks'])) {
            self::assertSame($vector['sinks'], $config->sinks(), 'active sinks');
        }
        if (isset($vector['effective'])) {
            $directives = array_column($config->effective($vector['sink']), 'directive');
            self::assertSame($vector['effective'], implode(', ', $directives), 'effective directives');
        }
        $this->assertCases($vector, $config, '');
    }

    /**
     * Checks that each env form loads to the same configuration, with the same diagnostics.
     *
     * Expanded and compact are written from what was parsed, so a LOG section without a usable key
     * and an invalid LOG_LEVEL leave no diagnostic behind there.
     *
     * @param array<string, mixed> $vector
     */
    #[DataProvider('vectors')]
    public function testRoundTrip(array $vector): void
    {
        [$config, , $diagnostics] = $this->build($vector, $vector['env']);
        // A refused configuration is exported from the same variables loaded with Drop.
        $source = $config ?? $this->build($vector, $vector['env'], OnError::Drop)[0];
        self::assertNotNull($source);

        foreach (['effective', 'expanded', 'compact'] as $form) {
            $kept = $form === 'effective' ? $diagnostics : array_values(array_filter(
                $diagnostics,
                static fn(Diagnostic $d): bool => !str_starts_with($d->code->value, 'E_SECTION_') && !str_ends_with($d->variable, 'LEVEL'),
            ));
            [$again, $againCodes] = $this->build($vector, $source->exportEnv()->$form());
            self::assertSame(self::codes($kept), $againCodes, "$form: diagnostics");
            $refused = ($vector['on_error'] ?? 'throw') === 'throw' && array_filter($kept, static fn(Diagnostic $d): bool => $d->isError()) !== [];
            self::assertSame($refused, $again === null, "$form: refused");
            if ($config !== null && $again !== null) {
                self::assertSame($config->sinks(), $again->sinks(), "$form: active sinks");
                $this->assertCases($vector, $again, "$form: ");
            }
        }
    }

    /**
     * Checks that a serialized and restored configuration decides as the original, for a cache.
     *
     * @param array<string, mixed> $vector
     */
    #[DataProvider('vectors')]
    public function testSerialized(array $vector): void
    {
        [$config] = $this->build($vector, $vector['env']);
        if ($config === null) {
            self::assertTrue(true, 'a refused configuration is never cached');
            return;
        }
        $copy = unserialize(serialize($config));
        self::assertInstanceOf(Config::class, $copy);
        self::assertSame($config->sinks(), $copy->sinks(), 'active sinks');
        self::assertSame($config->exportEnv()->effective(), $copy->exportEnv()->effective(), 'effective export');
        $this->assertCases($vector, $copy, 'serialized: ');
    }

    /**
     * Builds the configuration, or null when it is refused, with its diagnostics either way.
     *
     * The diagnostics come as codes and as the diagnostics themselves.
     *
     * @param array<string, mixed> $vector
     * @param array<string, string> $env
     *
     * @return array{?Config, list<string>, list<Diagnostic>}
     */
    private function build(array $vector, array $env, ?OnError $onError = null): array
    {
        try {
            $config = $this->load($vector, $env, $onError ?? OnError::from($vector['on_error'] ?? 'throw'));
            return [$config, self::codes($config->diagnostics()), $config->diagnostics()];
        } catch (ConfigException $e) {
            return [null, self::codes($e->diagnostics), $e->diagnostics];
        }
    }

    /**
     * @param array<string, mixed> $vector
     * @param array<string, string> $env
     */
    private function load(array $vector, array $env, OnError $onError): Config
    {
        $profiles = Vectors::profiles($vector, static::implemented());
        if ($profiles === null) {
            self::markTestSkipped('needs a profile this package does not implement');
        }
        return Config::builder()
            ->context($vector['context'] ?? null)
            ->extensions(static::extensions($profiles, $vector))
            ->onError($onError)
            ->separator($vector['separator'] ?? null)
            ->build($env);
    }

    /** @param array<string, mixed> $vector */
    private function assertCases(array $vector, Config $config, string $label): void
    {
        $levels = new Levels();
        foreach ($vector['cases'] ?? [] as $i => $case) {
            $fields = $case['fields'] ?? [];
            $severity = $levels->severity($case['level']) ?? throw new \InvalidArgumentException('Unknown level ' . $case['level']);
            $record = static::record($vector, $case, $severity, $fields);
            $filter = $config->filter($vector['sink']);
            $allowed = $filter !== null && !$filter->isOff() && $filter->allows($record);
            self::assertSame($case['expect'], $allowed, sprintf('%scase %d: %s', $label, $i, json_encode($case)));
        }
    }

    /**
     * @param list<Diagnostic> $diagnostics
     *
     * @return list<string>
     */
    private static function codes(array $diagnostics): array
    {
        return array_map(static fn(Diagnostic $d): string => $d->code->value, $diagnostics);
    }
}
