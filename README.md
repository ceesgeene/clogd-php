# clogd-php

[CLOGD (Compact Log Directives)](https://github.com/clogd/clogd-spec) for PHP: configure which log
records reach which sink through `LOG_*` environment variables.

Implements [CLOGD 0.2](https://clogd.github.io/spec/0.2/): `clogd/core` the Core profile,
`clogd/extended` also Fields, Patterns and Spans (`clogd 0.2 core+fields+patterns+spans`).

This is the development mono repo. Install the packages, not this repository:

| Package | What it holds |
| --- | --- |
| [`clogd/core`](packages/core) | The Core profile: sinks, levels per channel, globs, groups, contexts, level ranges, vetoes, the channel hierarchy and configuration exports. No dependencies. |
| [`clogd/extended`](packages/extended) | The extended profiles on top of Core: Fields (`{status>=500}`), Patterns (`~"^Deprecated"`) and Spans (`[request{user=5}]`). |
| [`clogd/monolog`](packages/monolog) | The Monolog 3 integration: each sink is a Monolog handler behind its own filter. |

```bash
composer require clogd/core      # Core only
composer require clogd/extended  # Core and the extended profiles
composer require clogd/monolog   # for Monolog 3
```

```php
use Clogd\Config;
use Clogd\Extended\Profiles;

$config = Config::builder()
    ->extensions(Profiles::all())
    ->separator('.')                 // optional: "app" also covers "app.db"
    ->build();                       // reads getenv(); build($env) reads an array
$filter = $config->filter('stderr'); // null when the sink is not active
```

`Config::fromEnv()` is `Config::builder()->build()`: the environment with every setting at its default.

`clogd/core` keeps its public API in `Clogd\`. Profile packages build on `Clogd\Extension\`;
`Clogd\Internal\` may change in any release.

## Development

PHP 8.3 or later and Composer.

```bash
composer install
composer test    # clogd/core alone, then all packages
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
