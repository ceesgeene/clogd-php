<?php

declare(strict_types=1);

namespace Clogd\Monolog;

/** Opt-in context helpers; the core never infers the context itself. */
final class Context
{
    /**
     * Returns 'cli' for the cli and phpdbg SAPIs, 'web' for every other SAPI, including cli-server.
     */
    public static function fromSapi(): string
    {
        return in_array(PHP_SAPI, ['cli', 'phpdbg'], true) ? 'cli' : 'web';
    }
}
