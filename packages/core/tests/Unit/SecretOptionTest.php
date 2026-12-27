<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Unit;

use Clogd\Config;
use Clogd\ConfigBuilder;
use Clogd\EnvExport;
use Clogd\SinkOption;
use PHPUnit\Framework\TestCase;

/** Secret sink options: the adapter gets the value, people never see it. */
final class SecretOptionTest extends TestCase
{
    private const DSN = 'https://key@sentry.example/1';

    private static function builder(): ConfigBuilder
    {
        return Config::builder()
            ->available(['stderr' => ['format'], 'sentry' => [SinkOption::secret('dsn')]])
            ->defaults(['SENTRY_DSN' => self::DSN]);
    }

    private static function config(): Config
    {
        return self::builder()->build(['LOG_SINKS' => 'stderr,sentry', 'LOG_STDERR_FORMAT' => 'json', 'LOG_SENTRY' => 'error']);
    }

    public function testTheAdapterGetsTheValue(): void
    {
        self::assertSame(['dsn' => self::DSN], self::config()->options('sentry'));
        self::assertSame(['format' => 'json'], self::config()->options('stderr'));
    }

    public function testExportsKeepTheValueAndRedactedExportsMaskIt(): void
    {
        $export = self::config()->exportEnv();
        self::assertSame(self::DSN, $export->effective()['LOG_SENTRY_DSN']);

        $redacted = $export->redacted();
        foreach (['effective' => $redacted->effective(), 'expanded' => $redacted->expanded(), 'compact' => $redacted->compact()] as $form => $env) {
            self::assertSame(EnvExport::REDACTED, $env['LOG_SENTRY_DSN'], $form);
            self::assertSame('json', $env['LOG_STDERR_FORMAT'], $form); // a plain option stays
        }
    }

    public function testDebugOutputNeverShowsTheValue(): void
    {
        foreach ([self::builder(), self::config(), self::config()->exportEnv()] as $object) {
            $dump = print_r($object, true);
            self::assertStringNotContainsString(self::DSN, $dump, $object::class);
            self::assertStringContainsString(EnvExport::REDACTED, $dump, $object::class);
        }
    }

    public function testTheEnvironmentIsASensitiveParameter(): void
    {
        $parameters = [
            new \ReflectionParameter([ConfigBuilder::class, 'build'], 'env'),
            new \ReflectionParameter([ConfigBuilder::class, 'defaults'], 'defaults'),
        ];
        foreach ($parameters as $parameter) {
            self::assertNotSame([], $parameter->getAttributes(\SensitiveParameter::class), $parameter->getDeclaringFunction()->getName() . ' $' . $parameter->getName());
        }
    }
}
