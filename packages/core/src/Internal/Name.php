<?php

declare(strict_types=1);

namespace Clogd\Internal;

/**
 * Sink, group, context and level names: ASCII, compared case-insensitively, "-" and "_" alike.
 *
 * @internal
 */
final class Name
{
    /**
     * Returns the canonical form of a name: trimmed, lowercase, "-" as "_".
     *
     * "My-Sink" and "my_sink" both give "my_sink".
     */
    public static function key(string $name): string
    {
        return strtolower(str_replace('-', '_', trim($name)));
    }

    /**
     * Tells whether a canonical key is a valid name.
     *
     * A valid name is a letter, then letters and digits, with single "_" between them.
     */
    public static function isValid(string $key): bool
    {
        return preg_match('/^[a-z][a-z0-9]*(_[a-z0-9]+)*$/', $key) === 1;
    }
}
