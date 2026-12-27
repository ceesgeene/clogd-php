<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Unit;

use Clogd\Config;
use Clogd\Diagnostic;
use Clogd\EnvExport;
use Clogd\OnError;
use Clogd\SinkOption;
use PHPUnit\Framework\TestCase;

/** Sink families: a name with * or ? in available() covers every active sink it matches. */
final class SinkFamilyTest extends TestCase
{
    private const DSN = 'https://key@sentry.example/1';

    public function testTheEnvironmentAddsSinksOfOneKind(): void
    {
        $config = Config::builder()
            ->available([
                'stderr' => [],
                'file_app' => ['path', 'rotate'], // its own entry wins over the family
                'file_*' => ['path'],
                'file_a*' => ['path', 'mode'],    // after file_*: never chosen
            ])
            ->onError(OnError::Drop)
            ->build([
                'LOG_SINKS' => 'stderr,file_errors,file_audit,file_app,syslog',
                'LOG_FILE_ERRORS_PATH' => '/var/log/errors.log',
                'LOG_FILE_AUDIT_PATH' => '/var/log/audit.log',
                'LOG_FILE_AUDIT_MODE' => '0600',
                'LOG_FILE_APP_PATH' => '/var/log/app.log',
                'LOG_FILE_APP_ROTATE' => 'daily',
            ]);
        self::assertSame(['stderr', 'file_errors', 'file_audit', 'file_app'], $config->sinks());
        self::assertSame(['W_UNKNOWN_SINK'], self::codes($config));
        self::assertSame(['path' => '/var/log/errors.log'], $config->options('file_errors'));
        self::assertSame(['path' => '/var/log/audit.log'], $config->options('file_audit'));
        self::assertSame(['path' => '/var/log/app.log', 'rotate' => 'daily'], $config->options('file_app'));
    }

    public function testAFamilyNeverMakesAReservedWordASink(): void
    {
        $config = Config::builder()
            ->available(['*' => []])
            ->onError(OnError::Drop)
            ->build(['LOG_SINKS' => 'stderr,level,include_x']);
        self::assertSame(['stderr'], $config->sinks());
        self::assertSame(['E_RESERVED_SINK', 'E_RESERVED_SINK'], self::codes($config));
    }

    public function testASecretOptionOfAFamilyIsMasked(): void
    {
        $builder = Config::builder()
            ->available(['sentry_*' => [SinkOption::secret('dsn')]])
            ->defaults(['SENTRY_US_DSN' => self::DSN]);
        self::assertStringNotContainsString(self::DSN, print_r($builder, true));

        $config = $builder->build(['LOG_SINKS' => 'sentry_eu', 'LOG_SENTRY_EU_DSN' => self::DSN]);
        self::assertSame(['dsn' => self::DSN], $config->options('sentry_eu'));
        self::assertStringNotContainsString(self::DSN, print_r($config, true));
        self::assertSame(EnvExport::REDACTED, $config->exportEnv()->redacted()->effective()['LOG_SENTRY_EU_DSN']);
    }

    /** @return list<string> */
    private static function codes(Config $config): array
    {
        return array_map(static fn(Diagnostic $d): string => $d->code->value, $config->diagnostics());
    }
}
