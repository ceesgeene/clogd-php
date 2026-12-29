# clogd/core

> This repository is a read-only split of [clogd/clogd-php](https://github.com/clogd/clogd-php).
> Please open issues and pull requests there.

[CLOGD (Compact Log Directives)](https://github.com/clogd/clogd-spec) for PHP: configure which log
records reach which sink through `LOG_*` environment variables.

This package holds the Core profile: sinks, levels per channel, globs, groups, contexts, level
ranges, vetoes, the channel hierarchy and configuration exports. It has no dependencies. For field,
pattern and span filters, add [`clogd/extended`](https://github.com/clogd/clogd-php-extended).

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

The public API is in `Clogd\`. Profile packages build on `Clogd\Extension\`; `Clogd\Internal\` may
change in any release.

## License

MIT
