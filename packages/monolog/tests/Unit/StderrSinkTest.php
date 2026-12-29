<?php

declare(strict_types=1);

namespace Clogd\Tests\Monolog\Unit;

use Clogd\Monolog\Sink\StderrSink;
use Monolog\Formatter\JsonFormatter;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\FingersCrossedHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

final class StderrSinkTest extends TestCase
{
    public function testJsonByDefault(): void
    {
        $handler = StderrSink::create();
        self::assertInstanceOf(StreamHandler::class, $handler);
        self::assertInstanceOf(JsonFormatter::class, $handler->getFormatter());
    }

    public function testLineFormatToAStream(): void
    {
        $handler = StderrSink::create(['format' => 'line']);
        self::assertInstanceOf(StreamHandler::class, $handler);
        self::assertInstanceOf(LineFormatter::class, $handler->getFormatter());
    }

    public function testABufferHoldsRecordsUntilItsLevel(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'clogd');
        self::assertIsString($path);
        try {
            $handler = StderrSink::create(['stream' => $path, 'format' => 'line', 'buffer' => 'error']);
            self::assertInstanceOf(FingersCrossedHandler::class, $handler);
            $handler->handle(self::record(Level::Info, 'held'));
            self::assertSame('', file_get_contents($path));
            $handler->handle(self::record(Level::Error, 'flushes'));
            $written = (string) file_get_contents($path);
            self::assertStringContainsString('held', $written);
            self::assertStringContainsString('flushes', $written);
        } finally {
            unlink($path);
        }
    }

    public function testBufferOffOrUnknownMeansNoBuffer(): void
    {
        self::assertInstanceOf(StreamHandler::class, StderrSink::create(['buffer' => 'off']));
        self::assertInstanceOf(StreamHandler::class, StderrSink::create(['buffer' => 'nonsense']));
    }

    private static function record(Level $level, string $message): LogRecord
    {
        return new LogRecord(new \DateTimeImmutable(), 'app', $level, $message);
    }
}
