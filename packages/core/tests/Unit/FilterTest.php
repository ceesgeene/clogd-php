<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Unit;

use Clogd\Config;
use Clogd\Extension\Condition;
use Clogd\Extension\Diagnostics;
use Clogd\Extension\FieldsExtension;
use Clogd\Extensions;
use Clogd\Filter;
use Clogd\Level;
use Clogd\Record;
use Clogd\Tests\Core\Conformance\VectorRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The level-only fast path in allows(), needsRecord(), channel vetoes, and what field filters read. */
final class FilterTest extends TestCase
{
    public function testLevelOnlyFilterNeedsNoRecord(): void
    {
        $filter = self::filter('warning, php=error, cron=off');
        self::assertFalse($filter->needsRecord());
        self::assertTrue($filter->allows(new VectorRecord('app', Level::Warning->value)));
        self::assertFalse($filter->allows(new VectorRecord('php', Level::Warning->value)));
        self::assertFalse($filter->allows(new VectorRecord('cron', Level::Emergency->value)));
    }

    public function testFastPathReadsNoField(): void
    {
        $record = new class implements Record {
            public function channel(): string
            {
                return 'app';
            }

            public function level(): int
            {
                return Level::Error->value;
            }

            public function message(): string
            {
                return '';
            }

            public function template(): ?string
            {
                return null;
            }

            public function field(string $path): mixed
            {
                throw new \LogicException("field($path) read on the fast path");
            }
        };
        self::assertTrue(self::filter('warning')->allows($record));
    }

    public function testConditionRuleOrVetoNeedsTheRecord(): void
    {
        self::assertTrue(self::filter('warning, app{uid=1}=debug', self::fields())->needsRecord());
        self::assertTrue(self::filter('warning, !{uid=1}', self::fields())->needsRecord());
    }

    public function testVetoStillAppliesWhenTheChannelHasNoConditionRules(): void
    {
        $filter = self::filter('info, !{uid=1}', self::fields());
        self::assertFalse($filter->allows(new VectorRecord('app', Level::Info->value, ['uid' => 1])));
        self::assertTrue($filter->allows(new VectorRecord('app', Level::Info->value, ['uid' => 2])));
        self::assertFalse($filter->allows(new VectorRecord('app', Level::Debug->value, ['uid' => 2])));
    }

    public function testRangeCeilingIsTheEndOfMaxsBand(): void
    {
        $filter = self::filter('info..warning');
        self::assertFalse($filter->needsRecord());
        self::assertTrue($filter->allows(new VectorRecord('app', 16)));
        self::assertFalse($filter->allows(new VectorRecord('app', Level::Error->value)));
        self::assertFalse($filter->allows(new VectorRecord('app', Level::Debug->value)));
        self::assertTrue($filter->mayAllow(Level::Warning->value, 'app'));
        self::assertFalse($filter->mayAllow(Level::Error->value, 'app'));
        self::assertSame(Level::Info->value, $filter->floor());
    }

    public function testMayAllowJoinsTheRangesOfConditionRules(): void
    {
        $filter = self::filter('error, app{uid=1}=debug..info', self::fields());
        self::assertTrue($filter->mayAllow(Level::Debug->value, 'app'));
        self::assertFalse($filter->mayAllow(Level::Warning->value, 'app'));
        self::assertTrue($filter->mayAllow(Level::Error->value, 'app'));
        self::assertFalse($filter->allows(new VectorRecord('app', Level::Error->value, ['uid' => 1])));
        self::assertTrue($filter->allows(new VectorRecord('app', Level::Error->value, ['uid' => 2])));
    }

    public function testFieldFiltersReadOnlyTheRecordsOwnFields(): void
    {
        $record = new class implements Record {
            /** @var array<string, mixed> */
            public array $fields = [];

            public function channel(): string
            {
                return 'http';
            }

            public function level(): int
            {
                return Level::Info->value;
            }

            public function message(): string
            {
                return 'GET /health';
            }

            public function template(): ?string
            {
                return '{method} {path}';
            }

            public function field(string $path): mixed
            {
                return $this->fields[$path] ?? null;
            }
        };
        $filter = self::filter('info, !{message=GET /health}, !{channel=http}', self::fields());
        self::assertTrue($filter->allows($record)); // neither the message nor the channel is a field

        $record->fields = ['message' => 'GET /health'];
        self::assertFalse($filter->allows($record));
    }

    public function testChannelVetoesNeedNoRecord(): void
    {
        $filter = self::filter('debug, app=error, !php|"legacy/import", !cron*');
        self::assertFalse($filter->needsRecord());
        self::assertFalse($filter->mayAllow(Level::Emergency->value, 'php'));
        self::assertFalse($filter->mayAllow(Level::Emergency->value, 'legacy/import'));
        self::assertFalse($filter->mayAllow(Level::Emergency->value, 'cron.daily'));
        self::assertTrue($filter->mayAllow(Level::Error->value, 'app'));
        self::assertFalse($filter->allows(new VectorRecord('php', Level::Emergency->value)));
        self::assertTrue($filter->allows(new VectorRecord('mail', Level::Debug->value)));
    }

    public function testAChannelVetoWithAFieldBlockNeedsTheRecord(): void
    {
        $filter = self::filter('info, !app{uid=1}', self::fields());
        self::assertTrue($filter->needsRecord());
        self::assertTrue($filter->mayAllow(Level::Info->value, 'app'));
        self::assertFalse($filter->allows(new VectorRecord('app', Level::Info->value, ['uid' => 1])));
        self::assertTrue($filter->allows(new VectorRecord('app', Level::Info->value, ['uid' => 2])));
        self::assertTrue($filter->allows(new VectorRecord('php', Level::Info->value, ['uid' => 1])));
    }

    public function testASeparatorMakesRulesCoverDescendants(): void
    {
        $directives = 'warning, orders=debug, orders::legacy=error, order*=info';
        $filter = self::filter($directives, separator: '::');
        self::assertTrue($filter->mayAllow(Level::Debug->value, 'orders::payment')); // longer prefix than order*
        self::assertFalse($filter->mayAllow(Level::Warning->value, 'orders::legacy::import')); // the deeper ancestor
        self::assertTrue($filter->mayAllow(Level::Info->value, 'orderservice')); // not a descendant: the glob
        self::assertFalse($filter->mayAllow(Level::Debug->value, 'orders::')); // no character after the separator

        $flat = self::filter($directives);
        self::assertFalse($flat->mayAllow(Level::Debug->value, 'orders::payment')); // flat: the glob
    }

    public function testAVetoWithAFieldBlockFollowsTheHierarchy(): void
    {
        $filter = self::filter('info, !app{uid=1}', self::fields(), '.');
        self::assertFalse($filter->allows(new VectorRecord('app.db', Level::Info->value, ['uid' => 1])));
        self::assertTrue($filter->allows(new VectorRecord('app.db', Level::Info->value, ['uid' => 2])));
    }

    public function testALongerPrefixBeatsMoreLiteralCharacters(): void
    {
        $filter = self::filter('warning, orders*=debug, *.payment=error, a*b*=error, abc*=debug');
        self::assertTrue($filter->mayAllow(Level::Debug->value, 'orders.payment'));
        self::assertTrue($filter->mayAllow(Level::Debug->value, 'abcb')); // abc* has the longer prefix
    }

    public function testSeveritiesOutsideTheScaleCountAsItsNearestEnd(): void
    {
        $filter = self::filter('warning, cron=off, app=error..emergency, debug=trace..trace');
        foreach ([25, 99, PHP_INT_MAX] as $severity) {
            self::assertFalse($filter->allows(new VectorRecord('cron', $severity)), "off, $severity");
            self::assertFalse($filter->mayAllow($severity, 'cron'), "off, $severity");
            self::assertTrue($filter->allows(new VectorRecord('app', $severity)), "error..emergency, $severity");
            self::assertTrue($filter->mayAllow($severity, 'app'), "error..emergency, $severity");
        }
        foreach ([0, -5, PHP_INT_MIN] as $severity) {
            self::assertTrue($filter->allows(new VectorRecord('debug', $severity)), "trace, $severity");
            self::assertFalse($filter->allows(new VectorRecord('php', $severity)), "warning, $severity");
        }
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSeparators(): iterable
    {
        yield 'glob' => ['*'];
        yield 'question mark' => ['?'];
        yield 'quote' => ['"'];
        yield 'whitespace' => [' / '];
    }

    #[DataProvider('invalidSeparators')]
    public function testAnInvalidSeparatorIsRefused(string $separator): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Config::builder()->separator($separator)->build([]);
    }

    /** Returns a stand-in Fields extension: "f=v" tests one field for one value. */
    private static function fields(): Extensions
    {
        return new Extensions(new class implements FieldsExtension {
            public function filter(string $text, string $variable, Diagnostics $d): ?Condition
            {
                [$field, $value] = explode('=', $text, 2);
                return new class ($field, $value) implements Condition {
                    public function __construct(private readonly string $field, private readonly string $value) {}

                    public function weight(): int
                    {
                        return 1;
                    }

                    public function matches(\Closure $lookup): bool
                    {
                        return (string) $lookup($this->field) === $this->value;
                    }
                };
            }
        });
    }

    private static function filter(string $directives, ?Extensions $extensions = null, ?string $separator = null): Filter
    {
        $filter = Config::builder()
            ->extensions($extensions ?? Extensions::none())
            ->separator($separator)
            ->build(['LOG_STDERR' => $directives])->filter('stderr');
        self::assertNotNull($filter);
        return $filter;
    }
}
