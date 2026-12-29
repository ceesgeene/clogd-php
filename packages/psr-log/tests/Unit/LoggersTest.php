<?php

declare(strict_types=1);

namespace Clogd\Tests\PsrLog\Unit;

use Clogd\Config;
use Clogd\Extended\Profiles;
use Clogd\PsrLog\ClogdLogger;
use Clogd\PsrLog\Loggers;
use Clogd\PsrLog\PsrRecord;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel;

final class LoggersTest extends TestCase
{
    public function testLevelsPerChannel(): void
    {
        $stderr = new CollectingLogger();
        $loggers = Loggers::build(Config::builder()->build(['LOG_STDERR' => 'warning,db=debug']), ['stderr' => $stderr]);

        $loggers->channel('app')->info('dropped');
        $loggers->channel('app')->error('kept');
        $loggers->channel('db')->debug('kept too');

        self::assertSame(['error kept', 'debug kept too'], $stderr->lines);
    }

    public function testEachSinkDecidesForItself(): void
    {
        $stderr = new CollectingLogger();
        $file = new CollectingLogger();
        $loggers = Loggers::build(
            Config::builder()->build(['LOG_SINKS' => 'stderr,file', 'LOG_STDERR' => 'error', 'LOG_FILE' => 'debug']),
            ['stderr' => $stderr, 'file' => $file],
        );

        $loggers->channel('app')->warning('only to the file');

        self::assertSame([], $stderr->lines);
        self::assertSame(['warning only to the file'], $file->lines);
    }

    public function testFieldsAndPatternsReadTheContextAndTheTemplate(): void
    {
        $stderr = new CollectingLogger();
        $config = Config::builder()->extensions(Profiles::all())->build(['LOG_STDERR' => 'info,app{user.id=5}=debug,!~"^Health"']);
        $app = Loggers::build($config, ['stderr' => $stderr])->channel('app');

        $app->debug('for user {name}', ['user' => ['id' => 5], 'name' => 'Ann']);
        $app->debug('for user {name}', ['user' => ['id' => 6], 'name' => 'Bob']);
        $app->info('Health check {id} passed', ['id' => 'db']);
        $app->info('Saved {id}', ['id' => 'db']);

        self::assertSame(['debug for user {name}', 'info Saved {id}'], $stderr->lines);
    }

    public function testAFactoryRunsOnlyForAnActiveSink(): void
    {
        $built = [];
        $factory = static function (array $options) use (&$built): CollectingLogger {
            $built[] = $options;
            return new CollectingLogger();
        };
        $config = Config::builder()->available(['file' => ['path'], 'stderr' => []])->build(['LOG_SINKS' => 'file', 'LOG_FILE' => 'info', 'LOG_FILE_PATH' => '/tmp/x']);
        Loggers::build($config, ['file' => $factory, 'stderr' => $factory]);

        self::assertSame([['path' => '/tmp/x']], $built);
    }

    public function testOneLoggerPerChannel(): void
    {
        $loggers = Loggers::build(Config::builder()->build([]), []);

        self::assertSame($loggers->channel('db'), $loggers->channel('db'));
    }

    public function testLevels(): void
    {
        self::assertSame(10, ClogdLogger::severity(LogLevel::NOTICE));
        self::assertSame(21, ClogdLogger::severity(LogLevel::EMERGENCY));
        self::assertSame(1, ClogdLogger::severity('trace'));
    }

    public function testAnUnknownLevelThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Loggers::build(Config::builder()->build([]), [])->channel('app')->log('loud', 'x');
    }

    public function testInterpolation(): void
    {
        $record = new PsrRecord('app', 9, 'User {name} ({id}), {missing}, {list}', ['name' => 'Ann', 'id' => 5, 'list' => [1]]);

        self::assertSame('User Ann (5), {missing}, {list}', $record->message());
        self::assertSame('User {name} ({id}), {missing}, {list}', $record->template());
    }
}

final class CollectingLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $lines = [];

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->lines[] = (is_string($level) ? $level : 'level') . ' ' . $message;
    }
}
