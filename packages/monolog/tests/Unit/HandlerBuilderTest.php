<?php

declare(strict_types=1);

namespace Clogd\Tests\Monolog\Unit;

use Clogd\EnvExport;
use Clogd\Extended\Profiles;
use Clogd\Monolog\HandlerBuilder;
use Clogd\Monolog\SinkRegistry;
use Clogd\SinkOption;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

final class HandlerBuilderTest extends TestCase
{
    private TestHandler $stderr;

    private TestHandler $sentry;

    /** @var array<string, string> */
    private array $sentryOptions = [];

    private HandlerBuilder $handlers;

    protected function setUp(): void
    {
        $this->stderr = new TestHandler();
        $this->sentry = new TestHandler();
        $registry = (new SinkRegistry())
            ->add('stderr', fn(array $o) => $this->stderr, ['format'])
            ->add('sentry', function (array $o) {
                $this->sentryOptions = $o;
                return $this->sentry;
            }, [SinkOption::secret('dsn')])
            ->add('My-Sink', static fn(array $o) => null)
            ->add('broken', static fn(array $o) => throw new \RuntimeException('no connection'));
        $this->handlers = new HandlerBuilder($registry);
    }

    public function testOnlyActiveSinksAreBuiltAndEachHasItsFilter(): void
    {
        $config = $this->handlers->config()->build([
            'LOG' => 'stderr: warning, app=debug; sentry: error',
            'LOG_SENTRY_DSN' => 'https://key@sentry.example/1',
        ]);
        $logger = new Logger('app', [$this->handlers->build($config)]);
        $logger->debug('app debug');
        $logger->withName('php')->error('php error');
        self::assertSame(['app debug', 'php error'], self::messages($this->stderr));
        self::assertSame(['php error'], self::messages($this->sentry));
        self::assertSame(['dsn' => 'https://key@sentry.example/1'], $this->sentryOptions);
    }

    public function testASecretOptionIsMaskedInDumps(): void
    {
        $config = $this->handlers->config()->build(['LOG_SINKS' => 'sentry', 'LOG_SENTRY_DSN' => 'https://key@sentry.example/1']);
        $dump = print_r($config, true);
        self::assertStringNotContainsString('key@sentry', $dump);
        self::assertStringContainsString(EnvExport::REDACTED, $dump);
    }

    public function testASinkThatIsOffIsNotBuilt(): void
    {
        $config = $this->handlers->config()->build(['LOG_SINKS' => 'stderr,sentry', 'LOG_SENTRY' => 'off']);
        $this->handlers->build($config);
        self::assertSame([], $this->sentryOptions);
    }

    public function testSinkNamesAreKeyedLikeTheCore(): void
    {
        $config = $this->handlers->config()->build(['LOG_SINKS' => 'my_sink,stderr']);
        self::assertSame(['my_sink', 'stderr'], $config->sinks());
        $logger = new Logger('app', [$this->handlers->build($config)]);
        $logger->warning('kept');
        self::assertSame(['kept'], self::messages($this->stderr));
    }

    public function testAFactoryThatThrowsIsSkippedAndRecorded(): void
    {
        $config = $this->handlers->config()->build(['LOG_SINKS' => 'broken,stderr']);
        $logger = new Logger('app', [$this->handlers->build($config)]);
        $logger->warning('kept');
        self::assertSame(['kept'], self::messages($this->stderr));
        self::assertSame(['Sink "broken" failed to build: no connection'], $this->handlers->errors());
    }

    public function testAFamilyBuildsEverySinkOfItsKind(): void
    {
        $built = [];
        $registry = (new SinkRegistry())->add('file_*', function (array $o) use (&$built) {
            $handler = new TestHandler();
            $built[$o['path'] ?? ''] = $handler;
            return $handler;
        }, ['path']);
        $handlers = new HandlerBuilder($registry);
        $config = $handlers->config()->build([
            'LOG' => 'file_errors: error; file_all: debug',
            'LOG_FILE_ERRORS_PATH' => 'errors.log',
            'LOG_FILE_ALL_PATH' => 'all.log',
        ]);
        $logger = new Logger('app', [$handlers->build($config)]);
        $logger->info('info');
        $logger->error('error');
        self::assertSame(['errors.log', 'all.log'], array_keys($built));
        self::assertSame(['error'], self::messages($built['errors.log']));
        self::assertSame(['info', 'error'], self::messages($built['all.log']));
    }

    public function testSpansFromARecordField(): void
    {
        $config = $this->handlers->config()
            ->extensions(Profiles::all())
            ->build(['LOG_STDERR' => 'warning, [request{user=5}]=debug']);
        $logger = new Logger('app', [$this->handlers->build($config, HandlerBuilder::spansField('extra.spans'))]);
        $logger->pushProcessor(static fn(LogRecord $r): LogRecord => $r->with(extra: ['spans' => [['name' => 'request', 'fields' => ['user' => $r->context['user']]]]]));
        $logger->debug('in request 5', ['user' => 5]);
        $logger->debug('in request 6', ['user' => 6]);
        self::assertSame(['in request 5'], self::messages($this->stderr));
    }

    /** @return list<string> */
    private static function messages(TestHandler $test): array
    {
        return array_map(static fn(LogRecord $r): string => $r->message, $test->getRecords());
    }
}
