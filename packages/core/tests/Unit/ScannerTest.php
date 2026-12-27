<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Unit;

use Clogd\Extension\Scanner;
use PHPUnit\Framework\TestCase;

final class ScannerTest extends TestCase
{
    public function testSplitSkipsBracketsBracesAndQuotes(): void
    {
        self::assertSame(
            ['warning', 'a[{f=1, g=2}]=debug', '~"x, y"', 'b'],
            Scanner::split('warning, a[{f=1, g=2}]=debug, ~"x, y", b', ','),
        );
    }

    public function testSplitKeepsEmptyPartsAndListDropsThem(): void
    {
        self::assertSame(['a', '', 'b'], Scanner::split('a,,b', ','));
        self::assertSame(['a', 'b'], Scanner::list('a,,b'));
    }

    public function testSplitSkipsEscapedQuotes(): void
    {
        self::assertSame(['[{q=~"a\",b"}]', 'c'], Scanner::split('[{q=~"a\",b"}], c', ','));
    }

    public function testFirstAndLastAtTopLevel(): void
    {
        self::assertSame(1, Scanner::first('a/b[/]/c', '/'));
        self::assertSame(6, Scanner::last('a/b[/]/c', '/'));
        self::assertNull(Scanner::first('[a=b]', '='));
    }

    public function testOutside(): void
    {
        self::assertSame('ab', Scanner::outside('a[{f=1}]"x"b'));
    }

    public function testBlockStartIsTheBracketThatMatchesTheFinalOne(): void
    {
        self::assertSame(8, Scanner::blockStart('a|b[req]{f=1}'));
        self::assertSame(3, Scanner::blockStart('a|b[req]'));
        self::assertSame(1, Scanner::blockStart('a[{f="]"}]'));
        self::assertNull(Scanner::blockStart('a|b'));
        self::assertNull(Scanner::blockStart('a[x]b'));
    }

    public function testBalanced(): void
    {
        self::assertTrue(Scanner::balanced('a[{f="]"}]'));
        self::assertTrue(Scanner::balanced('"a\"b"'));
        self::assertFalse(Scanner::balanced('a[{f=1]'));
        self::assertFalse(Scanner::balanced('a[{f=1}'));
        self::assertFalse(Scanner::balanced('"open'));
    }

    public function testClosingQuoteSkipsEscapes(): void
    {
        self::assertSame(5, Scanner::closingQuote('"a\"b" c', 0));
        self::assertNull(Scanner::closingQuote('"abc', 0));
    }

    public function testUnquoteTurnsOnlyQuoteAndBackslashEscapesBack(): void
    {
        self::assertSame('name="admin"', Scanner::unquote('"name=\"admin\""'));
        self::assertSame('a\b', Scanner::unquote('"a\\\\b"'));
        self::assertSame('\d+', Scanner::unquote('"\d+"'));
        self::assertSame('bare', Scanner::unquote(' bare '));
    }

    public function testStripCommentsDropsWholeCommentLinesOnly(): void
    {
        self::assertSame("a;\n  b # not a comment", Scanner::stripComments("# heading\na;\n  # indented\n  b # not a comment"));
    }
}
