# clogd-php

[CLOGD (Compact Log Directives)](https://github.com/clogd/clogd-spec) for PHP: configure which log
records reach which sink through `LOG_*` environment variables.

This is the development mono repo. Install the packages, not this repository:

| Package | What it holds |
| --- | --- |
| [`clogd/core`](packages/core) | The Core profile: sinks, levels per channel, globs, groups, contexts, level ranges, vetoes and the channel hierarchy. No dependencies. |

## Development

PHP 8.3 or later and Composer.

```bash
composer install
composer test    # PHPUnit
composer cs      # PER Coding Style 3.0; composer cs-fix applies it
composer analyse # PHPStan
```

Benchmarks that compare the implementations are in [clogd-bench](https://github.com/clogd/clogd-bench).

## License

MIT
