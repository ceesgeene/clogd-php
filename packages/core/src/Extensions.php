<?php

declare(strict_types=1);

namespace Clogd;

use Clogd\Extension\FieldsExtension;
use Clogd\Extension\PatternsExtension;
use Clogd\Extension\SpansExtension;

/**
 * The extended profiles a configuration implements.
 *
 * None by default: syntax of a missing profile gives E_UNSUPPORTED. clogd/extended provides all
 * three (Clogd\Extended\Profiles::all()).
 */
final class Extensions
{
    /** @throws \InvalidArgumentException when Spans is given without Fields (span blocks hold field filters) */
    public function __construct(
        public readonly ?FieldsExtension $fields = null,
        public readonly ?PatternsExtension $patterns = null,
        public readonly ?SpansExtension $spans = null,
    ) {
        if ($fields === null && $spans !== null) {
            throw new \InvalidArgumentException('The Spans profile needs the Fields profile.');
        }
    }

    /** Returns no extensions: Core only. */
    public static function none(): self
    {
        return new self();
    }

    /** @return list<Profile> the implemented profiles, Core first */
    public function profiles(): array
    {
        return array_values(array_filter([
            Profile::Core,
            $this->fields !== null ? Profile::Fields : null,
            $this->patterns !== null ? Profile::Patterns : null,
            $this->spans !== null ? Profile::Spans : null,
        ]));
    }

    public function has(Profile $profile): bool
    {
        return in_array($profile, $this->profiles(), true);
    }
}
