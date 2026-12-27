<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Conformance;

use Clogd\Extensions;
use Clogd\Profile;

/** The vectors clogd/core runs alone: profile core, and "implements: [core]". */
final class CoreVectorTest extends VectorTestCase
{
    protected static function implemented(): array
    {
        return [Profile::Core];
    }

    protected static function extensions(array $profiles, array $vector): Extensions
    {
        return Extensions::none();
    }
}
