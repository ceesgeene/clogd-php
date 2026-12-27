<?php

declare(strict_types=1);

namespace Clogd\Extension;

use Clogd\Diagnostic;
use Clogd\DiagnosticCode;

/** Collects the diagnostics of one load; profiles add theirs while parsing. */
final class Diagnostics
{
    /** @var array<string, Diagnostic> deduplicated: a shared directive is parsed once per sink */
    private array $items = [];

    /** @var array<string, Diagnostic> lint-only findings: Config::lint(), never Config::diagnostics() */
    private array $lint = [];

    public function add(DiagnosticCode $code, string $variable, string $text, string $message): void
    {
        $this->items[$code->value . "\0" . $variable . "\0" . $text] ??= new Diagnostic($code, $variable, $text, $message);
    }

    /** Adds a finding for Config::lint() only, such as W_NONPORTABLE_REGEX. */
    public function lint(DiagnosticCode $code, string $variable, string $text, string $message): void
    {
        $this->lint[$code->value . "\0" . $variable . "\0" . $text] ??= new Diagnostic($code, $variable, $text, $message);
    }

    /** @return list<Diagnostic> */
    public function linted(): array
    {
        return array_values($this->lint);
    }

    public function count(): int
    {
        return count($this->items);
    }

    /** @return list<Diagnostic> */
    public function all(): array
    {
        return array_values($this->items);
    }
}
