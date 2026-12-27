<?php

declare(strict_types=1);

namespace Clogd;

/**
 * An option a sink declares, read from LOG_<SINK>_<OPTION>.
 *
 * A plain string declares the same as new SinkOption($name). A secret option, such as a DSN or a
 * token, never shows its value in diagnostics, debug output or a redacted export.
 *
 *     Config::builder()->available(['file' => ['path'], 'sentry' => [SinkOption::secret('dsn')]]);
 */
final readonly class SinkOption
{
    public function __construct(
        public string $name,
        public bool $secret = false,
    ) {}

    public static function secret(string $name): self
    {
        return new self($name, true);
    }
}
