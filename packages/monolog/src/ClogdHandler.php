<?php

declare(strict_types=1);

namespace Clogd\Monolog;

use Clogd\Filter;
use Clogd\Record;
use Monolog\Handler\HandlerInterface;
use Monolog\Handler\HandlerWrapper;
use Monolog\LogRecord;

/**
 * One sink's handler behind its compiled Filter.
 */
final class ClogdHandler extends HandlerWrapper
{
    /** @var \Closure(LogRecord): Record */
    private readonly \Closure $toRecord;

    /** False when the levels decide alone: no record object is built, no field is read. */
    private readonly bool $needsRecord;

    /**
     * @param (\Closure(LogRecord): Record)|null $toRecord how a LogRecord becomes a CLOGD record;
     *        default MonologRecord, e.g. wrapped in RecordWithSpansField for spans from a field
     */
    public function __construct(
        HandlerInterface $handler,
        private readonly Filter $filter,
        ?\Closure $toRecord = null,
    ) {
        parent::__construct($handler);
        $this->toRecord = $toRecord ?? static fn(LogRecord $record): Record => new MonologRecord($record);
        $this->needsRecord = $filter->needsRecord();
    }

    public function isHandling(LogRecord $record): bool
    {
        // Monolog asks this before processors run: extra is still empty, so only
        // the cheap upper bound. The full decision is made in handle(). Without
        // field rules or vetoes the bound is exact, so processors never run for
        // records the sink drops.
        return $this->filter->mayAllow(Severity::fromLevel($record->level), $record->channel)
            && $this->handler->isHandling($record);
    }

    public function handle(LogRecord $record): bool
    {
        // Group handlers call handle() without isHandling(), so check again here.
        if (!$this->passes($record)) {
            return false;
        }
        return $this->handler->handle($record);
    }

    public function handleBatch(array $records): void
    {
        $records = array_values(array_filter($records, $this->passes(...)));
        if ($records !== []) {
            $this->handler->handleBatch($records);
        }
    }

    private function passes(LogRecord $record): bool
    {
        // mayAllow() first: no record object is built for records the levels already drop.
        if (!$this->filter->mayAllow(Severity::fromLevel($record->level), $record->channel)) {
            return false;
        }
        return !$this->needsRecord || $this->filter->allows(($this->toRecord)($record));
    }
}
