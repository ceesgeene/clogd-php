<?php

declare(strict_types=1);

namespace Clogd;

use Clogd\Internal\Rule;

/**
 * A filter's decisions for one channel, with the channel's rules resolved once.
 *
 * Filter::channel() returns it. An adapter gets it when it creates the logger for a channel, so
 * mayAllow() and allows() skip looking the channel up for every record. It decides exactly as the
 * Filter for records of this channel; conditions still read the record's own channel().
 */
final class ChannelFilter
{
    /** The top of the scale: the last severity of the FATAL band. */
    private const HIGHEST = 24;

    /**
     * @internal Filter::channel() creates it
     *
     * @param list<Rule> $conditionRules
     * @param \Closure(Record, Rule, list<Rule>, int): bool $decide the filter's decision past the fast path
     */
    public function __construct(
        public readonly string $channel,
        private readonly Rule $static,
        private readonly array $conditionRules,
        private readonly bool $needsRecord,
        private readonly bool $noVetoes,
        private readonly \Closure $decide,
    ) {}

    /** Filter::mayAllow() for this channel. */
    public function mayAllow(int $level): bool
    {
        $level = $level < 1 ? 1 : ($level > self::HIGHEST ? self::HIGHEST : $level);
        if ($level >= $this->static->level && $level < $this->static->below) {
            return true;
        }
        foreach ($this->conditionRules as $rule) {
            if ($level >= $rule->level && $level < $rule->below) {
                return true;
            }
        }
        return false;
    }

    /** Filter::needsRecord(). */
    public function needsRecord(): bool
    {
        return $this->needsRecord;
    }

    /** Filter::allows() for a record of this channel. */
    public function allows(Record $record): bool
    {
        $level = $record->level();
        $level = $level < 1 ? 1 : ($level > self::HIGHEST ? self::HIGHEST : $level);

        // Fast path: nothing for this channel reads a field, so the level decides alone.
        if ($this->conditionRules === []) {
            if ($level < $this->static->level || $level >= $this->static->below) {
                return false;
            }
            if ($this->noVetoes) {
                return true;
            }
        }

        return ($this->decide)($record, $this->static, $this->conditionRules, $level);
    }
}
