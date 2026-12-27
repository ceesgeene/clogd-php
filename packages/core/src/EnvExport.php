<?php

declare(strict_types=1);

namespace Clogd;

use Clogd\Extension\Scanner;
use Clogd\Internal\Name;

/** A loaded configuration written back out as variables, from Config::exportEnv(). */
final class EnvExport
{
    /**
     * @internal built by ConfigBuilder::build()
     *
     * @param list<string> $sinks active sinks
     * @param array<string, list<array{variable: string, directive: string}>> $directives sink => its directives
     * @param array<string, list<array{variable: string, directive: string}>> $groupDirectives referenced group => its directives
     * @param array<string, string> $effective variables that took effect, with prefix
     * @param array<string, true> $defaulted names, with prefix, that have an implementation default
     * @param list<string>|null $namedSinks sinks named by LOG sections, when they set the list
     */
    public function __construct(
        private readonly string $prefix,
        private readonly array $sinks,
        private readonly array $directives,
        private readonly array $groupDirectives,
        private readonly array $effective,
        private readonly array $defaulted,
        private readonly ?array $namedSinks,
    ) {}

    /**
     * Returns the variables that took effect, with prefix.
     *
     * A builder with the same settings and defaults builds the same configuration from them.
     *
     * @return array<string, string>
     */
    public function effective(): array
    {
        return $this->effective;
    }

    /**
     * Returns one variable per sink and per group, with no LOG and no LOG_LEVEL.
     *
     * LOG_<SINK> per active sink and LOG_GROUP_<NAME> per referenced group, each the last lead
     * followed by every item in order. Options, patterns and context stay as they are. Loaded again
     * with the same settings and defaults, it builds the same configuration.
     *
     * @return array<string, string>
     */
    public function expanded(): array
    {
        $env = $this->effective;
        unset($env[rtrim($this->prefix, '_')], $env[$this->prefix . 'LEVEL']);
        if ($this->namedSinks !== null) {
            $env[$this->prefix . 'SINKS'] = implode(',', $this->namedSinks); // LOG sections named them
        }
        foreach ($this->sinks as $sink) {
            $directive = self::merge($this->directives[$sink] ?? []);
            if ($directive !== '') {
                $env[$this->prefix . Config::envName($sink)] = $directive;
            }
        }
        foreach ($this->groupDirectives as $group => $directives) {
            $env[$this->prefix . 'GROUP_' . Config::envName($group)] = self::merge($directives);
        }
        ksort($env);
        return $env;
    }

    /**
     * Returns expanded() with sink and group directives folded into LOG sections.
     *
     * A variable that has a default stays as it is: the default would replace the section again on
     * loading.
     *
     * @return array<string, string>
     */
    public function compact(): array
    {
        $env = $this->expanded();
        $sections = [];
        $folded = [];
        foreach ($this->sinks as $sink) {
            $name = $this->prefix . Config::envName($sink);
            if (isset($env[$name]) && !isset($this->defaulted[$name])) {
                $sections[] = $sink . ': ' . $env[$name];
                $folded[] = $sink;
                unset($env[$name]);
            }
        }
        foreach (array_keys($this->groupDirectives) as $group) {
            $name = $this->prefix . 'GROUP_' . Config::envName($group);
            if (isset($env[$name]) && !isset($this->defaulted[$name])) {
                $sections[] = '@' . $group . ': ' . $env[$name];
                unset($env[$name]);
            }
        }

        // LOG_SINKS can go when the sections name exactly the active sinks and nothing else sets the list.
        $list = $this->prefix . 'SINKS';
        $byContext = array_filter(array_keys($env), static fn(string $n): bool => str_starts_with($n, $list . '_'));
        if (
            isset($env[$list]) && !isset($this->defaulted[$list]) && $byContext === [] && $folded === $this->sinks
            && array_map(Name::key(...), Scanner::list($env[$list])) === $this->sinks
        ) {
            unset($env[$list]);
        }

        if ($sections !== []) {
            $env[rtrim($this->prefix, '_')] = implode('; ', $sections);
        }
        ksort($env);
        return $env;
    }

    /**
     * Joins directives into one: the last lead, then every item in order.
     *
     * A "/regex" suffix becomes a ~"regex" item, because the suffix may only end a directive.
     *
     * @param list<array{variable: string, directive: string}> $directives
     */
    private static function merge(array $directives): string
    {
        $lead = null;
        $items = [];
        foreach ($directives as $directive) {
            $text = Scanner::stripComments($directive['directive']);
            $suffix = null;
            $slash = Scanner::first($text, '/');
            if ($slash !== null) {
                $suffix = trim(substr($text, $slash + 1));
                $text = substr($text, 0, $slash);
            }
            foreach (Scanner::split($text, ',') as $position => $item) {
                if ($item === '') {
                    continue;
                }
                if ($position === 0 && Scanner::last($item, '=') === null && strpbrk($item, '|@[{!~"') === false) {
                    $lead = $item; // only the last lead counts
                } else {
                    $items[] = $item;
                }
            }
            if ($suffix !== null && str_contains($suffix, '#')) {
                $items[] = '~' . $suffix; // invalid as a suffix, so kept unquoted: it stays invalid
            } elseif ($suffix !== null && $suffix !== '') {
                $items[] = '~"' . addcslashes($suffix, '"\\') . '"'; // escaped, so the quoted pattern reads back the same
            }
        }
        return implode(', ', $lead === null ? $items : [$lead, ...$items]);
    }
}
