<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Unit;

use Clogd\Extension\Glob;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GlobTest extends TestCase
{
    /** @return array<string, array{string, string, bool}> */
    public static function cases(): array
    {
        return [
            'star matches any run' => ['webform_*', 'webform_submission', true],
            'star matches nothing' => ['webform_*', 'webform_', true],
            'question mark is one character' => ['cr?n', 'cron', true],
            'question mark is not zero characters' => ['cr?n', 'crn', false],
            'anchored at the start' => ['cron', 'ultimate_cron', false],
            'anchored at the end' => ['cron*', 'my_cron', false],
            'case-sensitive' => ['Cron', 'cron', false],
            'dot is literal' => ['a.b', 'axb', false],
            'slash is literal' => ['a/*', 'a/b/c', true],
            'bracket is literal' => ['[x]', '[x]', true],
            'one code point, not one byte' => ['caf?', 'café', true],
            'regex characters are literal' => ['a+b', 'a+b', true],
        ];
    }

    #[DataProvider('cases')]
    public function testMatches(string $glob, string $value, bool $expected): void
    {
        self::assertSame($expected, Glob::matches($glob, $value));
    }

    public function testIsGlob(): void
    {
        self::assertTrue(Glob::isGlob('a*'));
        self::assertTrue(Glob::isGlob('a?'));
        self::assertFalse(Glob::isGlob('a[b]'));
    }
}
