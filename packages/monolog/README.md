# clogd/monolog

> This repository is a read-only split of [clogd/clogd-php](https://github.com/clogd/clogd-php).
> Please open issues and pull requests there.

[CLOGD (Compact Log Directives)](https://github.com/clogd/clogd-spec) for Monolog 3: decide
through `LOG_*` environment variables which records reach which handler.

```bash
composer require clogd/monolog
composer require clogd/extended   # optional: field filters, patterns and spans
```

```php
use Clogd\Monolog\Context;
use Clogd\Monolog\HandlerBuilder;
use Clogd\Monolog\RawMessageProcessor;
use Clogd\Monolog\Sink\StderrSink;
use Clogd\Monolog\SinkRegistry;
use Monolog\Logger;
use Monolog\Processor\PsrLogMessageProcessor;

$registry = (new SinkRegistry())
    ->add('stderr', StderrSink::create(...), StderrSink::OPTIONS)
    ->add('file', static fn(array $o) => new \Monolog\Handler\StreamHandler($o['path'] ?? '/var/log/app.log'), ['path']);

$handlers = new HandlerBuilder($registry);
$config = $handlers->config()                         // the core's ConfigBuilder, with the registry's sinks
    ->defaults(['LEVEL' => 'warning', 'SINKS' => 'stderr'])
    ->context(Context::fromSapi())                    // optional; nothing infers it for you
    ->build();                                        // reads getenv(); throws on a configuration error

$logger = new Logger('app', [$handlers->build($config)]);
$logger->pushProcessor(new PsrLogMessageProcessor()); // interpolates placeholders
$logger->pushProcessor(new RawMessageProcessor());    // pushed last, so it runs first: keeps the template
```

With that setup:

```bash
LOG='stderr: info, orders=debug; file: error'
LOG_SINKS=stderr,file
LOG_FILE_PATH=/var/log/errors.log
```

Each sink is a Monolog handler behind its own filter. Sinks are registered by name with the
options they read (`LOG_<SINK>_<OPTION>`); declare a secret one with `SinkOption::secret('dsn')`.
Only the active sinks are built, and a sink whose factory throws is skipped and listed in
`HandlerBuilder::errors()`.

Register a family to let the environment add sinks of one kind: with
`->add('file_*', $fileFactory, ['path'])`, `LOG_SINKS=file_errors,file_audit` builds two file
sinks, configured through `LOG_FILE_ERRORS_PATH` and `LOG_FILE_AUDIT_PATH`.

## License

MIT
