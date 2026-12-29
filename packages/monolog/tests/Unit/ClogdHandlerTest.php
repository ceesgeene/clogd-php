<?php

declare(strict_types=1);

namespace Clogd\Tests\Monolog\Unit;

use Clogd\Config;
use Clogd\Extended\Profiles;
use Clogd\Filter;
use Clogd\Monolog\ClogdHandler;
use Clogd\Monolog\RawMessageProcessor;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use Monolog\Processor\PsrLogMessageProcessor;
use PHPUnit\Framework\TestCase;

final class ClogdHandlerTest extends TestCase
{
    public function testLevelsPerChannel(): void
    {
        $test = new TestHandler();
        $logger = new Logger('app', [new ClogdHandler($test, self::filter('warning, app=debug, !cron'))]);
        $logger->debug('app debug');
        $logger->withName('php')->info('php info');
        $logger->withName('php')->warning('php warning');
        $logger->withName('cron')->emergency('cron emergency');
        self::assertSame(['app debug', 'php warning'], self::messages($test));
    }

    public function testProcessorsDoNotRunForRecordsTheLevelsDrop(): void
    {
        $runs = 0;
        $logger = new Logger('app', [new ClogdHandler(new TestHandler(), self::filter('warning'))]);
        $logger->pushProcessor(static function (LogRecord $record) use (&$runs): LogRecord {
            $runs++;
            return $record;
        });
        $logger->info('dropped');
        $logger->error('kept');
        self::assertSame(1, $runs);
    }

    public function testFieldFiltersSeeContextAndPatternsSeeTheTemplate(): void
    {
        $test = new TestHandler();
        $logger = new Logger('app', [new ClogdHandler($test, self::filter('warning, {user=5}=debug, !~"^Health"', true))]);
        $logger->pushProcessor(new PsrLogMessageProcessor());
        $logger->pushProcessor(new RawMessageProcessor());
        $logger->debug('Saved {id}', ['user' => 5, 'id' => 1]);
        $logger->debug('Saved {id}', ['user' => 6, 'id' => 2]);
        $logger->error('Health {state}', ['state' => 'bad']);
        self::assertSame(['Saved 1'], self::messages($test));
    }

    public function testHandleBatchKeepsOnlyRecordsThatPass(): void
    {
        $test = new TestHandler();
        $handler = new ClogdHandler($test, self::filter('warning'));
        $handler->handleBatch([self::record(Level::Info), self::record(Level::Error), self::record(Level::Debug)]);
        self::assertSame([Level::Error], array_map(static fn(LogRecord $r): Level => $r->level, $test->getRecords()));
    }

    private static function filter(string $directives, bool $extended = false): Filter
    {
        $builder = Config::builder();
        if ($extended) {
            $builder = $builder->extensions(Profiles::all());
        }
        $filter = $builder->build(['LOG_STDERR' => $directives])->filter('stderr');
        self::assertNotNull($filter);
        return $filter;
    }

    private static function record(Level $level): LogRecord
    {
        return new LogRecord(new \DateTimeImmutable(), 'app', $level, $level->getName());
    }

    /** @return list<string> */
    private static function messages(TestHandler $test): array
    {
        return array_map(static fn(LogRecord $r): string => $r->message, $test->getRecords());
    }
}
