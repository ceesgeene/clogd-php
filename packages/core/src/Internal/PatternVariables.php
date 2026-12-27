<?php

declare(strict_types=1);

namespace Clogd\Internal;

use Clogd\Extension\Condition;
use Clogd\Extension\Diagnostics;
use Clogd\Extension\PatternsExtension;

/**
 * The include and exclude variables of one scope: global ("") or one sink ("STDERR_").
 *
 * @internal
 */
final class PatternVariables
{
    /**
     * @param list<array{variable: string, pattern: string}> $include
     * @param list<array{variable: string, pattern: string}> $exclude
     */
    private function __construct(
        private readonly array $include,
        private readonly array $exclude,
    ) {}

    /**
     * Reads the INCLUDE and EXCLUDE variables after $start, by name and by prefix.
     *
     * @param \Closure(string): ?string $get value by name without prefix
     * @param \Closure(string): array<string, string> $withPrefix values by name prefix, without prefix
     * @param \Closure(string): string $display the name as shown in diagnostics
     */
    public static function read(string $start, \Closure $get, \Closure $withPrefix, \Closure $display): self
    {
        $scope = ['include' => [], 'exclude' => []];
        foreach (['include', 'exclude'] as $kind) {
            $base = $start . strtoupper($kind);
            $found = $withPrefix($base . '_');
            $plain = $get($base);
            if ($plain !== null) {
                $found = [$base => $plain] + $found;
            }
            foreach ($found as $name => $value) {
                $scope[$kind][] = ['variable' => $display((string) $name), 'pattern' => $value];
            }
        }
        return new self($scope['include'], $scope['exclude']);
    }

    /**
     * Returns the variables that set a pattern; an empty value disables a variable.
     *
     * @return list<string> names as shown in diagnostics
     */
    public function variables(): array
    {
        $set = array_filter([...$this->include, ...$this->exclude], static fn(array $p): bool => $p['pattern'] !== '');
        return array_column($set, 'variable');
    }

    /**
     * Returns the exclude vetoes, plus one veto that drops records matching no include.
     *
     * @return list<list<list<Condition>>>
     */
    public function vetoes(PatternsExtension $patterns, Diagnostics $d): array
    {
        $vetoes = $this->excludeVetoes($patterns, $d);
        $includes = $this->includeConditions($patterns, $d);
        if ($includes !== []) {
            $vetoes[] = [$includes];
        }
        return $vetoes;
    }

    /**
     * Returns one veto per exclude variable: the template matches P.
     *
     * @return list<list<list<Condition>>>
     */
    public function excludeVetoes(PatternsExtension $patterns, Diagnostics $d): array
    {
        $vetoes = [];
        foreach ($this->exclude as $p) {
            if ($p['pattern'] === '') {
                continue; // empty = disabled
            }
            $condition = $patterns->template($p['pattern'], false, $p['variable'], $d);
            if ($condition !== null) {
                $vetoes[] = [[$condition]];
            }
        }
        return $vetoes;
    }

    /**
     * Returns a condition "the template does not match P" per include variable.
     *
     * The caller ORs them into one veto.
     *
     * @return list<Condition>
     */
    public function includeConditions(PatternsExtension $patterns, Diagnostics $d): array
    {
        $includes = [];
        foreach ($this->include as $p) {
            if ($p['pattern'] === '') {
                continue;
            }
            $condition = $patterns->template($p['pattern'], true, $p['variable'], $d);
            if ($condition !== null) {
                $includes[] = $condition;
            }
        }
        return $includes;
    }
}
