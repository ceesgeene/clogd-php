<?php

declare(strict_types=1);

// The core suite runs as if clogd/extended were not installed: loading one of its classes fails.
require dirname(__DIR__, 3) . '/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    if (preg_match('/^Clogd\\\\(Fields|Patterns|Spans|Extended)\\\\/', $class) === 1) {
        throw new \LogicException("clogd/core loaded $class from clogd/extended.");
    }
}, true, true);
