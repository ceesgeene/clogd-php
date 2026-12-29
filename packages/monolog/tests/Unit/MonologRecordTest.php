<?php

declare(strict_types=1);

namespace Clogd\Tests\Monolog\Unit;

use Clogd\Level as ClogdLevel;
use Clogd\Monolog\MonologRecord;
use Clogd\Monolog\RawMessageProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

final class MonologRecordTest extends TestCase
{
    public function testChannelLevelAndMessage(): void
    {
        $record = new MonologRecord(self::record(message: 'Saved 5'));
        self::assertSame('app', $record->channel());
        self::assertSame(ClogdLevel::Warning->value, $record->level());
        self::assertSame('Saved 5', $record->message());
        self::assertNull($record->template());
    }

    public function testTheTemplateComesFromRawMessageProcessor(): void
    {
        $raw = (new RawMessageProcessor())(self::record(message: 'Saved {id}'));
        $interpolated = $raw->with(message: 'Saved 5');
        $record = new MonologRecord($interpolated);
        self::assertSame('Saved {id}', $record->template());
        self::assertSame('Saved 5', $record->message());
    }

    public function testRawMessageProcessorKeepsAnEarlierTemplate(): void
    {
        $processor = new RawMessageProcessor();
        $twice = $processor($processor(self::record(message: 'Saved {id}'))->with(message: 'Saved 5'));
        self::assertSame('Saved {id}', $twice->extra[RawMessageProcessor::KEY]);
    }

    public function testFieldsComeFromContextThenExtra(): void
    {
        $record = new MonologRecord(self::record(
            context: ['user' => ['id' => 5], 'both' => 'context', '@name' => 'Ada'],
            extra: ['both' => 'extra', 'request_id' => 'abc'],
        ));
        self::assertSame(5, $record->field('user.id'));
        self::assertSame('context', $record->field('both'));
        self::assertSame('extra', $record->field('extra.both'));
        self::assertSame('context', $record->field('context.both'));
        self::assertSame('abc', $record->field('request_id'));
        self::assertNull($record->field('context.request_id'));
        self::assertSame('Ada', $record->field('@name')); // a Drupal placeholder: the whole key
        self::assertNull($record->field('user.name'));
        self::assertNull($record->field('missing'));
    }

    /**
     * @param array<mixed> $context
     * @param array<mixed> $extra
     */
    private static function record(string $message = 'x', array $context = [], array $extra = []): LogRecord
    {
        return new LogRecord(new \DateTimeImmutable(), 'app', Level::Warning, $message, $context, $extra);
    }
}
