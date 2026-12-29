<?php

declare(strict_types=1);

namespace Clogd\Monolog\Sink;

use Clogd\Level as ClogdLevel;
use Clogd\Levels;
use Clogd\Monolog\Severity;
use Monolog\Formatter\JsonFormatter;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\FingersCrossed\ErrorLevelActivationStrategy;
use Monolog\Handler\FingersCrossedHandler;
use Monolog\Handler\HandlerInterface;
use Monolog\Handler\StreamHandler;
use Monolog\Level;

/**
 * The stderr sink: a stream handler, optionally behind a per-request buffer.
 *
 * Options (LOG_STDERR_<OPTION>):
 *   FORMAT       json (default) | line
 *   STREAM       php://stderr (default)
 *   BUFFER       level that flushes a per-request buffer (FingersCrossed), e.g. error
 *   BUFFER_SIZE  most records kept (default 200)
 */
final class StderrSink
{
    public const OPTIONS = ['format', 'stream', 'buffer', 'buffer_size'];

    /** @param array<string, string> $options */
    public static function create(array $options = []): HandlerInterface
    {
        $stream = new StreamHandler($options['stream'] ?? 'php://stderr', Level::Debug);
        $stream->setFormatter(match (strtolower($options['format'] ?? 'json')) {
            'line', 'text' => new LineFormatter(allowInlineLineBreaks: false, ignoreEmptyContextAndExtra: true),
            default => new JsonFormatter(includeStacktraces: true),
        });

        $severity = isset($options['buffer']) ? (new Levels())->severity($options['buffer']) : null;
        if ($severity === null || $severity >= ClogdLevel::Off->value) {
            return $stream;
        }

        return new FingersCrossedHandler(
            $stream,
            new ErrorLevelActivationStrategy(Severity::toLevel($severity)),
            bufferSize: max(0, (int) ($options['buffer_size'] ?? 200)),
        );
    }
}
