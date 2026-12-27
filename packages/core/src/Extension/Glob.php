<?php

declare(strict_types=1);

namespace Clogd\Extension;

/**
 * The spec's glob: * matches any run of characters, ? one character.
 *
 * Anchored and case-sensitive, on Unicode code points, with no special meaning for "/", "." or
 * "[".
 */
final class Glob
{
    /** @var array<string, string> */
    private static array $cache = [];

    public static function isGlob(string $s): bool
    {
        return strpbrk($s, '*?') !== false;
    }

    /**
     * Counts the code points before the first * or ?: the literal prefix rule selection ranks by.
     */
    public static function prefixLength(string $glob): int
    {
        return self::length(substr($glob, 0, strcspn($glob, '*?')));
    }

    /** Counts the code points other than * and ?. */
    public static function literalCount(string $glob): int
    {
        return self::length($glob) - strlen($glob) + strlen(str_replace(['*', '?'], '', $glob));
    }

    /** Counts the code points in a UTF-8 string, or the bytes for invalid UTF-8. */
    public static function length(string $s): int
    {
        return preg_match_all('/./su', $s) ?: strlen($s);
    }

    /**
     * Matches a channel name from a rule, group member or veto against a record's channel.
     *
     * The name is a glob, or a name that matches itself and, with a hierarchy separator, its
     * descendants (the name, the separator and at least one more character). A quoted name is never a
     * glob.
     */
    public static function nameMatches(string $name, bool $literal, string $channel, ?string $separator): bool
    {
        if (!$literal && self::isGlob($name)) {
            return self::matches($name, $channel);
        }
        if ($name === $channel) {
            return true;
        }
        return $separator !== null
            && strlen($channel) > strlen($name) + strlen($separator)
            && str_starts_with($channel, $name . $separator);
    }

    public static function matches(string $glob, string $value): bool
    {
        return preg_match(self::$cache[$glob] ??= self::toRegex($glob), $value) === 1;
    }

    public static function toRegex(string $glob): string
    {
        $out = '';
        foreach (preg_split('//u', $glob, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($glob) as $c) {
            $out .= match ($c) {
                '*' => '.*',
                '?' => '.',
                default => preg_quote($c, '~'),
            };
        }
        return '~^' . $out . '$~us';
    }
}
