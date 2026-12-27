<?php

declare(strict_types=1);

namespace Clogd\Extension;

use Clogd\Record;

/** The Spans profile: span blocks, and the spans around a record in the lookup. */
interface SpansExtension
{
    /**
     * Builds the condition of a span block: [name], [name{…}] or [{…}].
     *
     * It matches inside a span named $name (glob allowed, "*" = any) whose fields match all of
     * $inner.
     *
     * @param list<Condition> $inner
     */
    public function span(string $name, array $inner): Condition;

    /**
     * Returns the record's lookup with its spans added, for span conditions.
     *
     * Other fields stay the record's own. Called once per record that a condition is tested on.
     *
     * @param \Closure(string): mixed $own the core's keys and Record::field()
     *
     * @return \Closure(string): mixed
     */
    public function lookup(Record $record, \Closure $own): \Closure;
}
