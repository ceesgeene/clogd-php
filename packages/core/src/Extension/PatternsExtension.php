<?php

declare(strict_types=1);

namespace Clogd\Extension;

/**
 * The Patterns profile: regular expressions tested against the record's template.
 *
 * The template is read through the lookup key Condition::TEMPLATE. Core reads the pattern items,
 * directive patterns, the /regex suffix and the include and exclude variables. The profile does
 * not need Fields.
 */
interface PatternsExtension
{
    /**
     * Matches when the template matches $regex, or, with $negate, when it does not.
     *
     * @return Condition|null null after a diagnostic (E_INVALID_REGEX)
     */
    public function template(string $regex, bool $negate, string $variable, Diagnostics $d): ?Condition;
}
