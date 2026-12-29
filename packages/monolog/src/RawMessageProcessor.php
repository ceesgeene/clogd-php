<?php

declare(strict_types=1);

namespace Clogd\Monolog;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Keeps the message template before a placeholder processor fills it in.
 *
 * MonologRecord::template() then has it for patterns and the include and exclude variables. Must
 * run BEFORE the interpolating processor (Monolog runs the last-pushed first).
 */
final class RawMessageProcessor implements ProcessorInterface
{
    public const KEY = 'message_template';

    public function __invoke(LogRecord $record): LogRecord
    {
        if (isset($record->extra[self::KEY])) {
            return $record;
        }
        return $record->with(extra: [self::KEY => $record->message] + $record->extra);
    }
}
