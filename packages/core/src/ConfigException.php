<?php

declare(strict_types=1);

namespace Clogd;

/** Thrown by ConfigBuilder::build() with OnError::Throw when the configuration has errors. */
final class ConfigException extends \RuntimeException
{
    /** @param list<Diagnostic> $diagnostics every diagnostic, warnings included */
    public function __construct(public readonly array $diagnostics)
    {
        $errors = count(array_filter($diagnostics, static fn(Diagnostic $d): bool => $d->isError()));
        parent::__construct(sprintf(
            "The logging configuration has %d error%s:\n%s",
            $errors,
            $errors === 1 ? '' : 's',
            implode("\n", array_map(static fn(Diagnostic $d): string => '- ' . $d, $diagnostics)),
        ));
    }
}
