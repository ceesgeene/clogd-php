<?php

declare(strict_types=1);

namespace Clogd;

/** What Filter::check() can tell from a record's level and channel alone. */
enum Verdict
{
    /** No rule can pass this level for this channel: drop the record. */
    case Drop;

    /** The record passes whatever its fields are: no Record or allows() needed. */
    case Pass;

    /** The decision depends on fields: build a Record and call allows(). */
    case NeedsRecord;
}
