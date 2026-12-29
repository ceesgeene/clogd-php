<?php

declare(strict_types=1);

namespace Clogd\Monolog;

use Clogd\Record;
use Monolog\LogRecord;

/**
 * A Monolog LogRecord as a CLOGD record.
 *
 * message   $record->message (after processors)
 * template  extra[message_template] from RawMessageProcessor, else null (the core uses message)
 * context.x that bag only; extra.x likewise
 * x         context first, then extra; dotted paths dig into arrays
 *
 * Spans from a record field: wrap it in Clogd\Spans\RecordWithSpansField.
 */
final class MonologRecord implements Record
{
    public function __construct(private readonly LogRecord $record) {}

    public function channel(): string
    {
        return $this->record->channel;
    }

    public function level(): int
    {
        return Severity::fromLevel($this->record->level);
    }

    public function message(): string
    {
        return $this->record->message;
    }

    public function template(): ?string
    {
        $template = $this->record->extra[RawMessageProcessor::KEY] ?? null;
        return is_string($template) ? $template : null;
    }

    public function field(string $path): mixed
    {
        if (str_starts_with($path, 'context.')) {
            return self::dig($this->record->context, substr($path, 8))[1];
        }
        if (str_starts_with($path, 'extra.')) {
            return self::dig($this->record->extra, substr($path, 6))[1];
        }

        foreach ([$this->record->context, $this->record->extra] as $bag) {
            [$found, $value] = self::dig($bag, $path);
            if ($found) {
                return $value;
            }
        }
        return null;
    }

    /**
     * Looks up a field: the whole key first, then a dotted path.
     *
     * The whole key covers Drupal placeholders such as "@name" or "%name".
     *
     * @param array<mixed> $bag
     *
     * @return array{bool, mixed}
     */
    private static function dig(array $bag, string $path): array
    {
        if (array_key_exists($path, $bag)) {
            return [true, $bag[$path]];
        }
        $value = $bag;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return [false, null];
            }
            $value = $value[$key];
        }
        return [true, $value];
    }
}
