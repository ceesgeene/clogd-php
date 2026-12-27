# clogd-php

[CLOGD (Compact Log Directives)](https://github.com/clogd/clogd-spec) for PHP: configure which log
records reach which sink through `LOG_*` environment variables.

This is the development mono repo. Install the packages, not this repository:

| Package | What it holds |
| --- | --- |
| [`clogd/core`](packages/core) | The Core profile: sinks, levels per channel, globs, groups, contexts, level ranges, vetoes, the channel hierarchy and configuration exports. No dependencies. |

```bash
composer require clogd/core
```

```php
use Clogd\Config;

$config = Config::builder()
    ->separator('.')                 // optional: "app" also covers "app.db"
    ->build();                       // reads getenv(); build($env) reads an array
$filter = $config->filter('stderr'); // null when the sink is not active
```

`Config::fromEnv()` is `Config::builder()->build()`: the environment with every setting at its default.

Logger integrations live in their own repositories, such as `clogd/monolog`.

`clogd/core` keeps its public API in `Clogd\`. Profile packages build on `Clogd\Extension\`;
`Clogd\Internal\` may change in any release.

## Development

PHP 8.3 or later and Composer.

```bash
composer install
composer test    # PHPUnit
composer cs      # PER Coding Style 3.0; composer cs-fix applies it
composer analyse # PHPStan
```

The conformance tests read the vectors of the spec through `clogd/spec`. To test against a spec
checkout instead, point `CLOGD_VECTORS` at its `conformance/vectors` directory:

```bash
CLOGD_VECTORS=../clogd-spec/conformance/vectors composer test
```

Benchmarks that compare the implementations are in [clogd-bench](https://github.com/clogd/clogd-bench).

## License

MIT
