<?php

declare(strict_types=1);

namespace Clogd\Internal;

use Clogd\DiagnosticCode;
use Clogd\Extension\Condition;
use Clogd\Extension\Diagnostics;
use Clogd\Extension\PatternsExtension;
use Clogd\Extension\Scanner;

/**
 * The syntax of the Patterns profile inside a directive.
 *
 * Pattern items "~P" and "!~P", directive patterns "T~P=level" and the "/regex" suffix; P is
 * quoted or bare. The extension turns each pattern into a condition on the record's template.
 *
 * @internal
 */
final class PatternParser
{
    /** Characters that end a bare pattern. */
    private const PATTERN_END = "~/: \t\r\n=;,|[]{}\"";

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
     * Reads one or more "~P" / "!~P" from $s.
     *
     * @return list<array{bool, string}>|null negate, regex; null after a reported error
     */
    public function parse(string $s, string $variable): ?array
    {
        $item = $s;
        $out = [];
        $s = trim($s);
        while ($s !== '') {
            $negate = str_starts_with($s, '!~');
            if (!$negate && !str_starts_with($s, '~')) {
                $this->d->add(DiagnosticCode::InvalidItem, $variable, $item, str_starts_with($s, '=')
                    ? 'Pattern items have no level; quote a pattern that contains "=".'
                    : 'Expected ~pattern or !~pattern.');
                return null;
            }
            $s = ltrim(substr($s, $negate ? 2 : 1));

            if (str_starts_with($s, '"')) {
                $end = Scanner::closingQuote($s, 0);
                if ($end === null) {
                    return null; // reported as E_UNBALANCED
                }
                $regex = Scanner::unquote(substr($s, 0, $end + 1));
                $s = ltrim(substr($s, $end + 1));
            } else {
                $length = strcspn($s, self::PATTERN_END);
                // In "a!~b" the "!" starts the next pattern.
                if ($length > 0 && $s[$length - 1] === '!' && ($s[$length] ?? '') === '~') {
                    $length--;
                }
                $regex = substr($s, 0, $length);
                $s = ltrim(substr($s, $length));
            }

            if ($regex === '') {
                $this->d->add(DiagnosticCode::InvalidItem, $variable, $item, 'Empty pattern.');
                return null;
            }
            $out[] = [$negate, $regex];
        }
        return $out;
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
