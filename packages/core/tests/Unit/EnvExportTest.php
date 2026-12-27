<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Unit;

use Clogd\Config;
use PHPUnit\Framework\TestCase;

/** The three forms of Config::exportEnv(); the vectors check that each loads back the same. */
final class EnvExportTest extends TestCase
{
    public function testEffectiveHoldsOnlyWhatTookEffect(): void
    {
        $export = Config::builder()->build(['LOG_SINKS' => 'stderr', 'LOG_STDERR' => 'info', 'LOG_DBLOG' => 'error'])->exportEnv();
        self::assertSame(['LOG_SINKS' => 'stderr', 'LOG_STDERR' => 'info'], $export->effective());
    }

    public function testExpandedFoldsLogAndLogLevelIntoOneVariablePerSinkAndGroup(): void
    {
        $export = Config::builder()->build([
            'LOG_LEVEL' => 'notice',
            'LOG' => '*: @noise; stderr: info, php=error',
            'LOG_GROUP_NOISE' => 'cron=off',
        ])->exportEnv();
        self::assertSame([
            'LOG_GROUP_NOISE' => 'cron=off',
            'LOG_SINKS' => 'stderr',
            'LOG_STDERR' => 'info, @noise, php=error',
        ], $export->expanded());
    }

    public function testCompactFoldsSinksAndGroupsIntoSections(): void
    {
        $export = Config::builder()->build(['LOG_SINKS' => 'stderr', 'LOG_STDERR' => 'info, @noise', 'LOG_GROUP_NOISE' => 'cron=off'])->exportEnv();
        self::assertSame(['LOG' => 'stderr: info, @noise; @noise: cron=off'], $export->compact());
    }

    public function testCompactKeepsAVariableThatHasADefault(): void
    {
        $export = Config::builder()->defaults(['STDERR' => 'debug'])->build(['LOG_STDERR' => 'error'])->exportEnv();
        self::assertSame(['LOG_STDERR' => 'error'], $export->compact());
    }
}
