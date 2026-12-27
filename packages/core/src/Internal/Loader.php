<?php

declare(strict_types=1);

namespace Clogd\Internal;

use Clogd\Config;
use Clogd\ConfigException;
use Clogd\Diagnostic;
use Clogd\DiagnosticCode;
use Clogd\EnvExport;
use Clogd\Extension\Diagnostics;
use Clogd\Extension\Glob;
use Clogd\Extension\Scanner;
use Clogd\Extensions;
use Clogd\Filter;
use Clogd\Levels;
use Clogd\OnError;
use Clogd\SinkOption;

/**
 * One load of a configuration.
 *
 * The steps of ConfigBuilder::build(), in the order the spec gives them. Used once.
 *
 * @internal
 */
final class Loader
{
    private const RESERVED_SINKS = ['sinks', 'context', 'level', 'group', 'include', 'exclude', 'clogd'];

    private readonly Diagnostics $d;

    /**
     * @param array<string, list<SinkOption>>|null $available sink key => its options; null = any sink
     */
    public function __construct(
        private readonly Variables $vars,
        private readonly ?array $available,
        private readonly ?string $context,
        private readonly Levels $levels,
        private readonly Extensions $extensions,
        private readonly OnError $onError,
        private readonly ?string $separator,
    ) {
        $this->d = new Diagnostics();
    }

    /** @throws ConfigException with OnError::Throw, when there is an E_ diagnostic */
    public function load(): Config
    {
        $context = $this->context();
        [$sections, $named, $sectionGroups] = $this->sections();
        [$sinks, $namedSinks] = $this->activeSinks($context, $named);
        [$sinkVariables, $options, $patterns, $secretOptions, $secrets] = $this->sinkVariables($sinks);
        $globalPatterns = PatternVariables::read('', $this->vars->get(...), $this->vars->withPrefix(...), $this->vars->display(...));
        $base = $this->levelVariable();

        $parser = new Parser($this->groups($sectionGroups), $this->levels, $this->d, $this->extensions, $this->onError);
        [$sinks, $directives, $filters] = $this->compile($parser, $sinks, $sections, $base, $sinkVariables, $patterns, $globalPatterns);

        if ($this->onError === OnError::Throw && array_filter($this->d->all(), static fn(Diagnostic $x): bool => $x->isError()) !== []) {
            throw new ConfigException($this->d->all());
        }

        $groupDirectives = $parser->groups();
        return new Config(
            $context,
            $sinks,
            $directives,
            $filters,
            $options,
            $this->vars->unread(),
            $this->d,
            $groupDirectives,
            new EnvExport($this->vars->prefix, $sinks, $directives, $groupDirectives, $this->vars->effective(), $this->vars->defaulted(), $namedSinks, $secrets),
            $secretOptions,
        );
    }

    /**
     * Reads the context: LOG_CONTEXT, else the one set by the integration, else none.
     *
     * It is never inferred here.
     */
    private function context(): ?string
    {
        $context = $this->vars->get('CONTEXT') ?? $this->context;
        $context = $context === null || trim($context) === '' ? null : Name::key($context);
        if ($context !== null && !Name::isValid($context)) {
            $this->d->add(DiagnosticCode::InvalidName, $this->vars->display('CONTEXT'), $context, 'A context is ASCII: a letter, then letters, digits, "_" or "-".');
            return null;
        }
        return $context;
    }

    /**
     * Reads the single variable: sections separated by ";", each "keys: directive".
     *
     * @return array{list<array{keys: list<string>, group: bool, directive: string}>, list<string>, array<string, list<array{variable: string, directive: string}>>}
     *         the sections, the sinks they name, and the groups they define
     */
    private function sections(): array
    {
        $compact = $this->vars->compact;
        $sections = [];
        foreach (Scanner::split(Scanner::stripComments($this->vars->get('') ?? ''), ';') as $section) {
            if ($section === '') {
                continue;
            }
            $colon = Scanner::first($section, ':');
            if ($colon === null) {
                $this->d->add(DiagnosticCode::SectionNoKey, $compact, $section, 'A section starts with "keys:".');
                continue;
            }
            $keys = array_map(
                static fn(string $k): string => match (true) {
                    $k === '*', $k === '' => $k,
                    str_starts_with($k, '@') => '@' . Name::key(substr($k, 1)),
                    default => Name::key($k),
                },
                Scanner::split(substr($section, 0, $colon), '|'),
            );
            if (in_array('', $keys, true)) {
                $this->d->add(DiagnosticCode::SectionEmptyKey, $compact, $section, 'Empty key.');
                continue;
            }
            foreach ($keys as $k) {
                if ($k !== '*' && !Name::isValid(ltrim($k, '@'))) {
                    $this->d->add(DiagnosticCode::InvalidName, $compact, $k, 'Sink and group names are ASCII: a letter, then letters, digits, "_" or "-".');
                    continue 2;
                }
            }
            $groupKeys = array_filter($keys, static fn(string $k): bool => str_starts_with($k, '@'));
            if ($groupKeys !== [] && count($groupKeys) !== count($keys)) {
                $this->d->add(DiagnosticCode::SectionMixedKeys, $compact, $section, 'A section names sinks or groups, not both.');
                continue;
            }
            $sections[] = ['keys' => $keys, 'group' => $groupKeys !== [], 'directive' => substr($section, $colon + 1)];
        }

        $named = [];
        $sectionGroups = [];
        foreach ($sections as $s) {
            foreach ($s['keys'] as $key) {
                if ($s['group']) {
                    $sectionGroups[substr($key, 1)][] = ['variable' => $compact, 'directive' => $s['directive']];
                } elseif ($key !== '*' && !in_array($key, $named, true)) {
                    $named[] = $key;
                }
            }
        }
        return [$sections, $named, $sectionGroups];
    }

    /**
     * Reads the active sinks.
     *
     * LOG_SINKS_<CONTEXT> (with a context), else LOG_SINKS, else the sinks named in LOG, else stderr.
     *
     * @param list<string> $named sinks named in the single variable
     *
     * @return array{list<string>, list<string>|null} the active sinks, and the named ones when they decided
     */
    private function activeSinks(?string $context, array $named): array
    {
        $list = ($context !== null ? $this->vars->get('SINKS_' . Config::envName($context)) : null) ?? $this->vars->get('SINKS');
        $sinks = $list !== null ? array_map(Name::key(...), Scanner::list($list)) : ($named ?: ['stderr']);
        $namedSinks = $list === null && $named !== [] ? $named : null;
        $variable = $this->vars->display('SINKS');
        $sinks = array_values(array_filter(array_unique($sinks), function (string $sink) use ($variable): bool {
            if (!Name::isValid($sink)) {
                $this->d->add(DiagnosticCode::InvalidName, $variable, $sink, 'A sink name is ASCII: a letter, then letters, digits, "_" or "-".');
                return false;
            }
            if (in_array($sink, self::RESERVED_SINKS, true) || preg_match('/^(include|exclude)_/', $sink) === 1) {
                $this->d->add(DiagnosticCode::ReservedSink, $variable, $sink, 'A reserved word cannot be a sink name.');
                return false;
            }
            if ($this->available !== null && $this->declared($sink) === null) {
                $this->d->add(DiagnosticCode::UnknownSink, $variable, $sink, 'The implementation does not provide this sink.');
                return false;
            }
            return true;
        }));
        return [$sinks, $namedSinks];
    }

    /**
     * Reads the variables of each active sink.
     *
     * By sink name: its directive variable, declared options and pattern variables; and which options
     * are secret, by sink and by full variable name.
     *
     * @param list<string> $sinks
     *
     * @return array{array<string, array{variable: string, directive: string}>, array<string, array<string, string>>, array<string, PatternVariables>, array<string, array<string, true>>, list<string>}
     */
    private function sinkVariables(array $sinks): array
    {
        $sinkVariables = [];
        $options = [];
        $patterns = [];
        $secretOptions = [];
        $secrets = [];
        foreach ($sinks as $sink) {
            $env = Config::envName($sink);
            $value = $this->vars->get($env);
            if ($value !== null) {
                $sinkVariables[$sink] = ['variable' => $this->vars->display($env), 'directive' => $value];
            }
            foreach ($this->declared($sink) ?? [] as $option) {
                $variable = $env . '_' . strtoupper($option->name);
                $value = $this->vars->get($variable);
                if ($value !== null) {
                    $options[$sink][strtolower($option->name)] = $value;
                }
                if ($option->secret) {
                    $secretOptions[$sink][strtolower($option->name)] = true;
                    $secrets[] = $this->vars->display($variable);
                }
            }
            $patterns[$sink] = PatternVariables::read($env . '_', $this->vars->get(...), $this->vars->withPrefix(...), $this->vars->display(...));
        }
        return [$sinkVariables, $options, $patterns, $secretOptions, $secrets];
    }

    /**
     * Reads LOG_LEVEL: one level name, the base directive of every sink.
     *
     * @return array{variable: string, directive: string}|null
     */
    private function levelVariable(): ?array
    {
        $level = $this->vars->get('LEVEL');
        if ($level === null) {
            return null;
        }
        if (strpbrk($level, ',|@[{!=~/"') === false && $this->levels->severity($level) !== null) {
            return ['variable' => $this->vars->display('LEVEL'), 'directive' => trim($level)];
        }
        $this->d->add(DiagnosticCode::UnknownLevel, $this->vars->display('LEVEL'), $level, 'LOG_LEVEL takes one level name.');
        return null;
    }

    /**
     * Returns the group lookup, used when a directive references a group.
     *
     * LOG_GROUP_<NAME> replaces "@name:" sections.
     *
     * @param array<string, list<array{variable: string, directive: string}>> $sectionGroups
     *
     * @return \Closure(string): ?list<array{variable: string, directive: string}>
     */
    private function groups(array $sectionGroups): \Closure
    {
        $vars = $this->vars;
        return static function (string $name) use ($vars, $sectionGroups): ?array {
            $variable = 'GROUP_' . Config::envName($name);
            $value = $vars->get($variable);
            if ($value !== null) {
                return [['variable' => $vars->display($variable), 'directive' => $value]];
            }
            return $sectionGroups[$name] ?? null;
        };
    }

    /**
     * Builds the directives and a compiled filter for each active sink.
     *
     * A sink that would lose a filter that keeps records out is not built, unless errors are dropped.
     *
     * @param list<string> $sinks
     * @param list<array{keys: list<string>, group: bool, directive: string}> $sections
     * @param array{variable: string, directive: string}|null $base
     * @param array<string, array{variable: string, directive: string}> $sinkVariables
     * @param array<string, PatternVariables> $patterns
     *
     * @return array{list<string>, array<string, list<array{variable: string, directive: string}>>, array<string, Filter>}
     */
    private function compile(Parser $parser, array $sinks, array $sections, ?array $base, array $sinkVariables, array $patterns, PatternVariables $globalPatterns): array
    {
        $d = $this->d;
        $patternsExtension = $this->extensions->patterns;
        // Include and exclude variables keep records out: unless errors are dropped, losing one stops the sink.
        $stops = $this->onError !== OnError::Drop;
        $unsupported = static function (PatternVariables $scope, string $what) use ($d, $stops): bool {
            foreach ($scope->variables() as $variable) {
                $d->add(DiagnosticCode::Unsupported, $variable, '', 'Needs the Patterns profile, which this configuration does not implement' . ($stops ? '; ' . $what . ' not built.' : '.'));
            }
            return $stops && $scope->variables() !== [];
        };
        // Without Patterns, a global include or exclude variable stops every sink.
        if ($patternsExtension === null && $unsupported($globalPatterns, 'no sink is')) {
            $sinks = [];
        }
        $before = $d->count();
        $globalVetoes = $patternsExtension !== null ? $globalPatterns->vetoes($patternsExtension, $d) : [];
        if ($stops && $d->count() > $before) {
            $sinks = []; // a global include or exclude variable is invalid
        }

        $directives = [];
        $filters = [];
        foreach ($sinks as $i => $sink) {
            $list = $base !== null ? [$base] : [];
            if (isset($sinkVariables[$sink])) {
                $list[] = $sinkVariables[$sink];
            } else {
                foreach ($sections as $s) {
                    if (!$s['group'] && (in_array($sink, $s['keys'], true) || in_array('*', $s['keys'], true))) {
                        $list[] = ['variable' => $this->vars->compact, 'directive' => $s['directive']];
                    }
                }
            }
            if ($patternsExtension === null && $unsupported($patterns[$sink], 'the sink is')) {
                unset($sinks[$i]);
                continue;
            }
            // Sink includes stay separate: Filter ORs them with the sink's "~P" items.
            $vetoes = $globalVetoes;
            $includes = [];
            if ($patternsExtension !== null) {
                $before = $d->count();
                array_push($vetoes, ...$patterns[$sink]->excludeVetoes($patternsExtension, $d));
                $includes = $patterns[$sink]->includeConditions($patternsExtension, $d);
                if ($stops && $d->count() > $before) {
                    unset($sinks[$i]); // an include or exclude variable of this sink is invalid
                    continue;
                }
            }
            $filter = Filter::compile($list, $parser, $vetoes, $includes, $this->extensions->spans, $this->separator);
            if ($filter === null) {
                unset($sinks[$i]); // blocked: it would lose a veto, pattern item or include
                continue;
            }
            $directives[$sink] = $list;
            $filters[$sink] = $filter;
        }
        return [array_values($sinks), $directives, $filters];
    }

    /**
     * Returns the options a sink declares, or null when the implementation does not provide it.
     *
     * A sink's own entry wins, then the first family (a name with * or ?) that matches it, in the
     * order given.
     *
     * @return list<SinkOption>|null
     */
    private function declared(string $sink): ?array
    {
        if (isset($this->available[$sink])) {
            return $this->available[$sink];
        }
        foreach ($this->available ?? [] as $name => $options) {
            if (Glob::isGlob((string) $name) && Glob::matches((string) $name, $sink)) {
                return $options;
            }
        }
        return null;
    }
}
