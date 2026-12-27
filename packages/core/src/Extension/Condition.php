<?php

declare(strict_types=1);

namespace Clogd\Extension;

/**
 * A test on a record that rules and vetoes hold.
 *
 * Core builds channel vetoes (ChannelMatch); the extensions build the rest (clogd/extended has
 * field, pattern and span conditions).
 */
interface Condition
{
    /**
     * Lookup keys for what the core answers from the Record methods.
     *
     * They start with "\0", so no field path can reach them: field filters only ever see the record's
     * own fields.
     */
    public const CHANNEL = "\0channel";
    public const TEMPLATE = "\0template";

    /** Returns the weight in rule selection: more weight is more specific. */
    public function weight(): int;

    /** @param \Closure(string): mixed $lookup field path or lookup key => value, null when missing */
    public function matches(\Closure $lookup): bool;
}
