<?php

declare(strict_types=1);

namespace Clogd\PsrLog;

use Clogd\Record;

/**
 * A PSR-3 call as a CLOGD record.
 *
 * The template is the message as logged, with its {placeholders}; message() fills them in from the
 * context as PSR-3 describes. Fields are the context: a whole key first, then a dotted path into
 * nested arrays.
 */
final class PsrRecord implements Record
{
    private ?string $message = null;

    /** @param array<mixed> $context */
    public function __construct(
        private readonly string $channel,
        private readonly int $severity,
        private readonly string $template,
        private readonly array $context,
    ) {}

    public function channel(): string
    {
        return $this->channel;
    }

    public function level(): int
    {
        return $this->severity;
    }

    public function message(): string
    {
        return $this->message ??= self::interpolate($this->template, $this->context);
    }

    public function template(): string
    {
        return $this->template;
    }

    public function field(string $path): mixed
    {
        if (array_key_exists($path, $this->context)) {
            return $this->context[$path];
        }
        $value = $this->context;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }
        return $value;
    }

    /**
     * Fills in {placeholders} with context values that read as text; others stay as they are.
     *
     * @param array<mixed> $context
     */
    public static function interpolate(string $template, array $context): string
    {
        if (!str_contains($template, '{')) {
            return $template;
        }
        $replace = [];
        foreach ($context as $key => $value) {
            if ($value === null || is_scalar($value) || $value instanceof \Stringable) {
                $replace['{' . $key . '}'] = (string) $value;
            }
        }
        return strtr($template, $replace);
    }
}
