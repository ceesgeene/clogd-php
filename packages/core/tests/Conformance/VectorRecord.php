<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Conformance;

use Clogd\Record;

/**
 * A record from a vector case.
 *
 * It holds a channel, severity, message, template and fields. Fields named "message" or
 * "template" are ordinary fields. Dotted paths dig into nested arrays; a key that holds the whole
 * path wins.
 */
class VectorRecord implements Record
{
    /** @param array<string, mixed> $fields */
    public function __construct(
        private readonly string $channel,
        private readonly int $level,
        private readonly array $fields = [],
        private readonly string $message = '',
        private readonly ?string $template = null,
    ) {}

    public function channel(): string
    {
        return $this->channel;
    }

    public function level(): int
    {
        return $this->level;
    }

    public function message(): string
    {
        return $this->message;
    }

    public function template(): ?string
    {
        return $this->template;
    }

    public function field(string $path): mixed
    {
        if (array_key_exists($path, $this->fields)) {
            return $this->fields[$path];
        }
        $value = $this->fields;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }
        return $value;
    }
}
