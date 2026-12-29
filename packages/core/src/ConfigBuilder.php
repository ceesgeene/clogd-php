<?php

declare(strict_types=1);

namespace Clogd;

use Clogd\Extension\Glob;
use Clogd\Internal\Loader;
use Clogd\Internal\Name;
use Clogd\Internal\Variables;

/**
 * The settings for a Config, and the one step that reads the environment with them.
 *
 * An integration and an application both give settings. Immutable: every setter returns a new
 * builder, so an integration can hand a preset builder to the application, and one builder can
 * load several environments.
 *
 *     $config = Config::builder()
 *         ->available(['stderr' => [], 'file' => ['path']])
 *         ->separator('.')
 *         ->build();
 */
final class ConfigBuilder
{
    /**
     * @param array<string, string> $defaults
     * @param array<string, list<SinkOption>>|null $available
     */
    private function __construct(
        private readonly string $prefix = 'LOG_',
        #[\SensitiveParameter]
        private readonly array $defaults = [],
        private readonly ?array $available = null,
        private readonly ?string $context = null,
        private readonly Levels $levels = new Levels(),
        private readonly Extensions $extensions = new Extensions(),
        private readonly OnError $onError = OnError::Throw,
        private readonly ?string $separator = null,
    ) {}

    /**
     * Creates a builder: Core only, errors refuse the configuration, flat channels, the LOG_ prefix.
     */
    public static function create(): self
    {
        return new self();
    }

    /** Sets the prefix of every variable; the compact variable is the prefix without its "_". */
    public function prefix(string $prefix): self
    {
        return $this->with(prefix: $prefix);
    }

    /** @param array<string, string> $defaults implementation defaults; names without prefix, '' = the compact variable */
    public function defaults(#[\SensitiveParameter] array $defaults): self
    {
        return $this->with(defaults: $defaults);
    }

    /**
     * Sets the sinks the implementation provides, each with the options it declares.
     *
     * An option is a name, or a SinkOption such as SinkOption::secret('dsn'). null = any sink, no
     * options.
     *
     * A sink name with * or ? is a family, such as 'file_*': every active sink it matches gets its
     * options, so the environment can add sinks of one kind. A sink's own entry wins, then the first
     * family that matches it, in the order given.
     *
     * @param array<string, list<string|SinkOption>>|null $available
     */
    public function available(?array $available): self
    {
        if ($available !== null) {
            $normalized = [];
            foreach ($available as $sink => $options) {
                // "my-sink" and "my_sink" are one sink.
                $normalized[Name::key((string) $sink)] = array_map(
                    static fn(string|SinkOption $o): SinkOption => $o instanceof SinkOption ? $o : new SinkOption($o),
                    $options,
                );
            }
            $available = $normalized;
        }
        return $this->with(available: $available);
    }

    /** Sets the context, as the integration knows it; null = none. LOG_CONTEXT still wins. */
    public function context(?string $context): self
    {
        return $this->with(context: $context);
    }

    public function levels(Levels $levels): self
    {
        return $this->with(levels: $levels);
    }

    /**
     * Sets the extended profiles; without them, Core only.
     *
     * Syntax of a profile without its extension gives E_UNSUPPORTED. clogd/extended has all three:
     * Profiles::all().
     */
    public function extensions(Extensions $extensions): self
    {
        return $this->with(extensions: $extensions);
    }

    /**
     * Sets what errors do.
     *
     * Throw refuses the configuration (the default); Block drops what is invalid but builds no sink
     * that would lose a filter that keeps records out; Drop drops what is invalid and builds every
     * sink.
     */
    public function onError(OnError $onError): self
    {
        return $this->with(onError: $onError);
    }

    /**
     * Sets the channel hierarchy separator, such as "." or "::".
     *
     * A rule for a channel then also covers its descendants. null or '' = flat channels (the
     * default).
     *
     * @throws \InvalidArgumentException when the separator contains whitespace, '"', '*' or '?'
     */
    public function separator(?string $separator): self
    {
        $separator = $separator === '' ? null : $separator;
        if ($separator !== null && preg_match('/[\s"*?]/u', $separator) === 1) {
            throw new \InvalidArgumentException('A channel separator may not contain whitespace, \'"\', \'*\' or \'?\'.');
        }
        return $this->with(separator: $separator);
    }

    /**
     * Reads the configuration, by looking up names.
     *
     * Only pattern variables are found by prefix. To put values above the environment, such as from a
     * command-line flag, merge them in: build([...getenv(), 'LOG_STDERR' => 'debug']).
     *
     * @param array<string, string>|null $env the variables; null = getenv()
     *
     * @throws ConfigException with OnError::Throw, when there is an E_ diagnostic
     */
    public function build(#[\SensitiveParameter] ?array $env = null): Config
    {
        $variables = new Variables($this->prefix, $this->defaults, $env ?? getenv());
        return (new Loader($variables, $this->available, $this->context, $this->levels, $this->extensions, $this->onError, $this->separator))->load();
    }

    /**
     * Returns a hash of the settings and of the variables build($env) would read, for a cache key.
     *
     * Two builders with the same settings give the same fingerprint for the same variables; any
     * change to a setting, to a variable with the prefix or to the library's Config::VERSION gives
     * another. Secret values only enter the hash.
     *
     * @param array<string, string>|null $env the variables; null = getenv()
     */
    public function fingerprint(#[\SensitiveParameter] ?array $env = null): string
    {
        $prefix = strtoupper($this->prefix);
        $compact = rtrim($prefix, '_');
        $mine = [];
        foreach ($env ?? getenv() as $name => $value) {
            $upper = strtoupper((string) $name);
            if ($upper === $compact || str_starts_with($upper, $prefix)) {
                $mine[$upper] = (string) $value;
            }
        }
        ksort($mine);

        return sha1(Config::VERSION . "\0" . serialize($this) . "\0" . serialize($mine));
    }

    /**
     * Returns a copy with the given settings changed.
     *
     * null keeps a setting; for the settings that may be null, false keeps it.
     *
     * @param array<string, string>|null $defaults
     * @param array<string, list<SinkOption>>|null|false $available
     */
    private function with(
        ?string $prefix = null,
        ?array $defaults = null,
        array|false|null $available = false,
        string|false|null $context = false,
        ?Levels $levels = null,
        ?Extensions $extensions = null,
        ?OnError $onError = null,
        string|false|null $separator = false,
    ): self {
        return new self(
            $prefix ?? $this->prefix,
            $defaults ?? $this->defaults,
            $available === false ? $this->available : $available,
            $context === false ? $this->context : $context,
            $levels ?? $this->levels,
            $extensions ?? $this->extensions,
            $onError ?? $this->onError,
            $separator === false ? $this->separator : $separator,
        );
    }

    /**
     * Shows the settings in var_dump() and print_r(), with the defaults of secret options masked.
     *
     * @return array<array-key, mixed>
     */
    public function __debugInfo(): array
    {
        $secret = [];
        foreach ($this->available ?? [] as $sink => $options) {
            foreach ($options as $option) {
                if ($option->secret) {
                    $secret[Config::envName($sink) . '_' . strtoupper($option->name)] = true;
                }
            }
        }
        $defaults = $this->defaults;
        foreach (array_keys($defaults) as $name) {
            $name = (string) $name;
            foreach (array_keys($secret) as $variable) {
                if ($variable === strtoupper($name) || Glob::matches($variable, strtoupper($name))) {
                    $defaults[$name] = EnvExport::REDACTED;
                }
            }
        }
        $info = get_object_vars($this);
        $info['defaults'] = $defaults;
        return $info;
    }
}
