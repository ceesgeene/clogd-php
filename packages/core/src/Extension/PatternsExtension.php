<?php

declare(strict_types=1);

namespace Clogd\Extension;

/**
 * The Patterns profile: regular expressions tested against the record's template.
 *
 * The template is read through the lookup key Condition::TEMPLATE. Core finds the pattern items,
 * directive patterns, the /regex suffix and the include and exclude variables; the profile reads
 * the patterns in them and builds the conditions. The profile does not need Fields.
 */
interface PatternsExtension
{
    /**
     * Reads one or more "~P" and "!~P" from $text, each P quoted or bare.
     *
     * @return list<array{bool, string}>|null negate and regex per pattern; null after a diagnostic
     *         (E_INVALID_ITEM)
     */
    public function patterns(string $text, string $variable, Diagnostics $d): ?array;

    /**
     * Matches when the template matches $regex, or, with $negate, when it does not.
     *
     * @return Condition|null null after a diagnostic (E_INVALID_REGEX)
     */
    public function template(string $regex, bool $negate, string $variable, Diagnostics $d): ?Condition;
}
