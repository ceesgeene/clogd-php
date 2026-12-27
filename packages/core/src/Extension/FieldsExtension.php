<?php

declare(strict_types=1);

namespace Clogd\Extension;

/** The Fields profile: what one filter inside {…} means. Core parses the brackets around it. */
interface FieldsExtension
{
    /**
     * Builds one filter, such as f, !f, f=a|b*, f!=a, f=~"re", f>=500 or ?f!=x.
     *
     * @return Condition|null null after a diagnostic: the item is dropped
     */
    public function filter(string $text, string $variable, Diagnostics $d): ?Condition;
}
