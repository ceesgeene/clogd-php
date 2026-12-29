<?php

declare(strict_types=1);

namespace Clogd\Internal;

use Clogd\DiagnosticCode;
use Clogd\Extension\Condition;
use Clogd\Extension\Diagnostics;
use Clogd\Extension\PatternsExtension;
use Clogd\Extension\Scanner;

/**
 * Where the Patterns profile sits in a directive.
 *
 * Finds pattern items "~P" and "!~P", directive patterns "T~P=level" and the "/regex" suffix, so
 * core can report them as E_UNSUPPORTED without the profile. The extension reads the patterns and
 * turns each into a condition on the record's template.
 *
 * @internal
 */
final class PatternParser
{
    public function __construct(
        private readonly Diagnostics $d,
        private readonly PatternsExtension $patterns,
    ) {}

    /** Tells whether $item is a pattern item: "~P" or "!~P" at the start of an item. */
    public static function isItem(string $item): bool
    {
        return str_starts_with($item, '~') || str_starts_with($item, '!~');
    }

    /**
     * Splits Rust's "/regex" suffix off a directive: everything after the first top-level "/".
     *
     * @return array{string, ?string} the directive without the suffix, the trimmed regex or null
     */
    public static function splitSuffix(string $directive): array
    {
        $slash = Scanner::first($directive, '/');
        if ($slash === null) {
            return [$directive, null];
        }
        return [substr($directive, 0, $slash), trim(substr($directive, $slash + 1))];
    }

    /**
     * Splits directive patterns off a target: "a[s]{f=v}!~P" => ["a[s]{f=v}", "!~P"].
     *
     * @return array{string, ?string} the target, the pattern text or null
     */
    public static function splitTarget(string $target): array
    {
        $tilde = Scanner::first($target, '~');
        if ($tilde === null) {
            return [$target, null];
        }
        $cut = $tilde > 0 && $target[$tilde - 1] === '!' ? $tilde - 1 : $tilde;
        return [trim(substr($target, 0, $cut)), substr($target, $cut)];
    }

    /**
     * Reads one or more "~P" / "!~P" from $s, through the extension.
     *
     * @return list<array{bool, string}>|null negate, regex; null after a reported error
     */
    public function parse(string $s, string $variable): ?array
    {
        return $this->patterns->patterns($s, $variable, $this->d);
    }

    /**
     * Parses one pattern item.
     *
     * "!~P" becomes a veto on a matching template; "~P" joins the include veto as a not-matching
     * condition.
     *
     * @param list<list<list<Condition>>> $vetoes
     * @param list<Condition> $includes
     *
     * @return bool false when the item was invalid and dropped
     */
    public function item(string $item, string $variable, array &$vetoes, array &$includes): bool
    {
        $patterns = $this->parse($item, $variable);
        if ($patterns === null) {
            return false;
        }
        if (count($patterns) !== 1) {
            $this->d->add(DiagnosticCode::InvalidItem, $variable, $item, 'A pattern item holds one pattern.');
            return false;
        }
        return $this->add($patterns[0], $variable, $vetoes, $includes);
    }

    /**
     * Parses the "/regex" suffix, the same as a final item ~"regex".
     *
     * @param list<list<list<Condition>>> $vetoes
     * @param list<Condition> $includes
     *
     * @return bool false when the suffix was invalid and dropped
     */
    public function suffix(string $regex, string $variable, array &$vetoes, array &$includes): bool
    {
        if ($regex === '') {
            $this->d->add(DiagnosticCode::InvalidItem, $variable, '/', 'Empty regex after "/".');
            return false;
        }
        return $this->add([false, $regex], $variable, $vetoes, $includes);
    }

    /**
     * Returns the directive patterns as conditions on the template.
     *
     * They are added to every block of the directive.
     *
     * @param list<array{bool, string}> $patterns negate, regex
     *
     * @return list<Condition>|null null when one does not compile: never widen a rule
     */
    public function conditions(array $patterns, string $variable): ?array
    {
        $conditions = [];
        foreach ($patterns as [$negate, $regex]) {
            $condition = $this->patterns->template($regex, $negate, $variable, $this->d);
            if ($condition === null) {
                return null;
            }
            $conditions[] = $condition;
        }
        return $conditions;
    }

    /**
     * @param array{bool, string} $pattern negate, regex
     * @param list<list<list<Condition>>> $vetoes
     * @param list<Condition> $includes
     *
     * @return bool false when the pattern does not compile
     */
    private function add(array $pattern, string $variable, array &$vetoes, array &$includes): bool
    {
        [$negate, $regex] = $pattern;
        // "!~P" vetoes records whose template matches; "~P" joins the include veto as "does not match".
        $condition = $this->patterns->template($regex, !$negate, $variable, $this->d);
        if ($condition === null) {
            return false;
        }
        if ($negate) {
            $vetoes[] = [[$condition]];
        } else {
            $includes[] = $condition;
        }
        return true;
    }
}
