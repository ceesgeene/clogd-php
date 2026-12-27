<?php

declare(strict_types=1);

namespace Clogd\Internal;

use Clogd\Extension\Condition;
use Clogd\Extension\Glob;

/**
 * The channel test of a channel veto "!name".
 *
 * It holds one or more names, each a name, a glob or a quoted literal name. Core builds it; a veto
 * that holds nothing else is decided by the channel alone, without a Record.
 *
 * @internal
 */
final class ChannelMatch implements Condition
{
    /**
     * @param list<array{string, bool}> $names name or glob, literal (quoted)
     * @param ?string $separator the channel hierarchy separator; null = flat channels
     */
    public function __construct(
        private readonly array $names,
        private readonly ?string $separator = null,
    ) {}

    /** Returns the same test with the filter's hierarchy separator. */
    public function withSeparator(?string $separator): self
    {
        return new self($this->names, $separator);
    }

    public function weight(): int
    {
        return 1;
    }

    public function matches(\Closure $lookup): bool
    {
        $channel = $lookup(self::CHANNEL);
        return is_string($channel) && $this->matchesChannel($channel);
    }

    public function matchesChannel(string $channel): bool
    {
        foreach ($this->names as [$name, $literal]) {
            if (Glob::nameMatches($name, $literal, $channel, $this->separator)) {
                return true;
            }
        }
        return false;
    }
}
