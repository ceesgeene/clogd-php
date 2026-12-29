# clogd/psr-log

> This repository is a read-only split of [clogd/clogd-php](https://github.com/clogd/clogd-php).
> Please open issues and pull requests there.

[CLOGD (Compact Log Directives)](https://github.com/clogd/clogd-spec) for PSR-3: a filtering
`Psr\Log\LoggerInterface` per channel. Each call goes to the PSR-3 logger of every sink whose `LOG_*`
directives allow it; the inner loggers can be anything that implements PSR-3.

```bash
composer require clogd/psr-log
```

```php
use Clogd\Config;
use Clogd\PsrLog\Loggers;

// LOG_SINKS=stderr,file picks the active sinks; LOG_STDERR, LOG_FILE, ... their directives
$loggers = Loggers::build(Config::builder()->available(['stderr' => [], 'file' => ['path']])->build(), [
    'stderr' => $stderrLogger,                                    // a ready PSR-3 logger
    'file' => fn(array $options) => new FileLogger($options['path'] ?? 'app.log'), // built only when active
]);

$db = $loggers->channel('db');                // one LoggerInterface per channel
$db->info('Query took {ms} ms', ['ms' => 12]);
```

- **Levels:** the eight PSR-3 levels map to CLOGD's canonical names; any other CLOGD level name works
    too, and an unknown level throws `Psr\Log\InvalidArgumentException`, as PSR-3 requires.
- **Template and message:** patterns match the message as logged, with its `{placeholders}`;
    `PsrRecord::message()` fills them in from the context, as PSR-3 describes.
- **Fields:** the context, by whole key first, then as a dotted path into nested arrays (`{user.id=5}`).
- **Cost:** each channel resolves its rules once; a call to a sink whose levels decide alone builds
    no record. The inner loggers get the call unchanged: level, message and context.

With `clogd/extended`, add `->extensions(\Clogd\Extended\Profiles::all())` to the builder for field
filters, patterns and spans. PSR-3 has no spans, so span blocks never match here.

## License

MIT
