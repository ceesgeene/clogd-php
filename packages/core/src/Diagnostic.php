<?php

declare(strict_types=1);

namespace Clogd;

final class Diagnostic
{
    public function __construct(
        public readonly DiagnosticCode $code, // ->value is the normative E_* or W_* code
        public readonly string $variable,  // e.g. LOG_STDERR
        public readonly string $text,      // the offending text
        public readonly string $message,   // implementation-defined
    ) {}

    public function isError(): bool
    {
        return $this->code->isError();
    }

    public function __toString(): string
    {
        return sprintf('%s in %s: %s (%s)', $this->code->value, $this->variable, $this->message, $this->text);
    }
}
