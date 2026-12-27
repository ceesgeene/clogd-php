<?php

declare(strict_types=1);

namespace Clogd;

/**
 * The spec's conformance profiles.
 *
 * clogd/core implements Core; Extensions adds the extended profiles, which clogd/extended
 * provides.
 */
enum Profile: string
{
    case Core = 'core';         // levels, channels, globs, groups, sections, sinks, context
    case Fields = 'fields';     // field blocks {…}, comparisons, vetoes, reserved fields
    case Patterns = 'patterns'; // pattern items, directive patterns, /regex, include and exclude variables
    case Spans = 'spans';       // span blocks […], span vetoes

    /** Returns the profile this one builds on; null for Core. */
    public function requires(): ?self
    {
        return match ($this) {
            self::Core => null,
            self::Fields => self::Core,
            self::Patterns, self::Spans => self::Fields,
        };
    }
}
