<?php

declare(strict_types=1);

namespace Clogd;

/** What ConfigBuilder::build() does with a configuration that has errors (E_ diagnostics). */
enum OnError: string
{
    /**
     * Refuses the configuration: the default.
     *
     * build() throws a ConfigException that holds every diagnostic.
     */
    case Throw = 'throw';

    /**
     * Drops what is invalid, but builds no sink that would lose a filter that keeps records out.
     *
     * Such a filter is a veto, a pattern item, the /regex suffix, or an include or exclude variable.
     */
    case Block = 'block';

    /** Drops what is invalid and builds every sink; diagnostics are the only trace. */
    case Drop = 'drop';
}
