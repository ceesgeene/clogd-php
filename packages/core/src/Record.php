<?php

declare(strict_types=1);

namespace Clogd;

/**
 * One log record, as an adapter presents it to the core.
 */
interface Record
{
    /** Returns the channel name as the logger gives it; "" for a record without one. */
    public function channel(): string;

    /**
     * Returns the severity, 1-24 on the OpenTelemetry scale.
     *
     * Level::band() gives its canonical level. Filters count a severity above 24 as 24 and one below 1
     * as 1.
     */
    public function level(): int;

    /** Returns the final message text, after placeholders are filled in. */
    public function message(): string;

    /**
     * Returns the message before placeholders are filled in, when the logging library keeps it.
     *
     * Returns null when it keeps none: patterns then match message().
     */
    public function template(): ?string;

    /**
     * Returns one of the record's own fields, for field filters such as {user.id=5}.
     *
     * A field is data the record carries, such as its context. Any name can be asked for, "message"
     * and "channel" included: return a value only when the record has a field of that name, never the
     * message or channel themselves. null means missing.
     */
    public function field(string $path): mixed;
}
