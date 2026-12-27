<?php

declare(strict_types=1);

namespace Clogd\Internal;

use Clogd\Extension\Condition;
use Clogd\Extension\Glob;

/**
 * One rule of a sink's filter: a channel (or any), conditions, and a level range.
 *
 * @internal
 */
final class Rule
{
    /**
     * @param ?string $channel name (with a separator: also its descendants) or glob; null = any channel
     * @param list<Condition> $conditions all must match
     * @param int $level threshold severity: the lowest that passes
     * @param int $below ceiling: the lowest severity above a range "min..max"; PHP_INT_MAX = none
     * @param bool $literal a quoted channel name: matched exactly, never as a glob
     */
    public function __construct(
        public readonly ?string $channel,
        public readonly array $conditions,
        public readonly int $level,
        public readonly int $order,
        public readonly int $below = PHP_INT_MAX,
        public readonly bool $literal = false,
    ) {}

    public function passes(int $severity): bool
    {
        return $severity >= $this->level && $severity < $this->below;
    }

    /** @param ?string $separator the channel hierarchy separator; null = flat channels */
    public function matchesChannel(string $channel, ?string $separator = null): bool
    {
        return $this->channel === null || Glob::nameMatches($this->channel, $this->literal, $channel, $separator);
    }

    /**
     * Returns the rule's rank: the higher, the more specific.
     *
     * Conditions first, then any channel name over none, the longest literal prefix (a glob's
     * characters before the first * or ?, or a whole name), the most literal characters, a name over
     * a glob, more filters, later definition. For the channel a rule is chosen for, a matching name is
     * the channel itself or one of its ancestors, so the exact match always has the longest prefix.
     *
     * @return array{int, int, int, int, int, int, int}
     */
    public function specificity(): array
    {
        $glob = $this->channel !== null && !$this->literal && Glob::isGlob($this->channel);
        $length = $this->channel === null ? 0 : Glob::length($this->channel);

        return [
            $this->conditions === [] ? 0 : 1,
            $this->channel === null ? 0 : 1,
            $glob ? Glob::prefixLength($this->channel) : $length,
            $glob ? Glob::literalCount($this->channel) : $length,
            $this->channel !== null && !$glob ? 1 : 0,
            array_sum(array_map(static fn(Condition $c): int => $c->weight(), $this->conditions)),
            $this->order,
        ];
    }
}
