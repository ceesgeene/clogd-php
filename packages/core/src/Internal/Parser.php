<?php

declare(strict_types=1);

namespace Clogd\Internal;

use Clogd\DiagnosticCode;
use Clogd\Extension\Condition;
use Clogd\Extension\Diagnostics;
use Clogd\Extension\FieldsExtension;
use Clogd\Extension\Scanner;
use Clogd\Extension\SpansExtension;
use Clogd\Extensions;
use Clogd\Level;
use Clogd\Levels;
use Clogd\OnError;
use Clogd\Profile;

/**
 * Turns directives into resolved rules, vetoes and includes.
 *
 * A resolved rule is array{?string, list<Condition>, array{int, int}, bool}: channel (null = any),
 * the conditions that must all match, the level range: threshold and ceiling (PHP_INT_MAX = none),
 * and whether the channel was quoted (matched exactly, never as a glob).
 * A veto is list<list<Condition>>: one list of conditions (AND); several vetoes are OR.
 * Includes are "template does not match P" conditions from "~P" items; the caller joins them, with the
 * sink's include variables, into one veto.
 *
 * A target is "names[span]{fields}": a span block (Spans profile), then a field block (Fields
 * profile), both optional and ANDed. Core parses the full grammar; the extensions turn filters,
 * patterns and span blocks into
 * conditions. Syntax of a profile without its extension is reported as E_UNSUPPORTED and dropped. When what is dropped
 * keeps records out (a veto, a pattern item, the /regex suffix), the directive is blocked: its
 * sink must not be built.
 *
 * @internal
 */
final class Parser
{
    /**
     * @var array<string, array{?array{int, int}, list<array{string, list<array{bool, string}>, ?array{int, int}, string}>, list<list<list<Condition>>>, list<Condition>, bool}|null>
     *      default, members (target, patterns, level, variable), pattern-item vetoes, includes, blocked
     */
    private array $parsedGroups = [];

    /** @var array<string, list<array{variable: string, directive: string}>> directives of every group looked up */
    private array $groupDirectives = [];

    private readonly ?PatternParser $patterns;

    /** Set when something that keeps records out was dropped; read and reset by directive(). */
    private bool $blocked = false;

    /** @return array<string, list<array{variable: string, directive: string}>> referenced groups and their directives */
    public function groups(): array
    {
        return $this->groupDirectives;
    }

    /**
     * @param \Closure(string): ?list<array{variable: string, directive: string}> $groups lowercase name => directives, looked up on first reference
     */
    public function __construct(
        private readonly \Closure $groups,
        private readonly Levels $levels,
        private readonly Diagnostics $d,
        private readonly Extensions $extensions = new Extensions(),
        private readonly OnError $onError = OnError::Block,
    ) {
        $this->patterns = $extensions->patterns !== null ? new PatternParser($d, $extensions->patterns) : null;
    }

    /**
     * @return array{?array{int, int}, list<array{?string, list<Condition>, array{int, int}, bool}>, list<list<list<Condition>>>, list<Condition>, bool}
     *         lead level range, resolved rules, vetoes, includes, blocked (the sink must not be built)
     */
    public function directive(string $directive, string $variable): array
    {
        $this->blocked = false;
        [$lead, $entries, $vetoes, $includes] = $this->items($directive, $variable, false);

        $rules = [];
        foreach ($entries as [$target, $patterns, $level]) {
            array_push($rules, ...$this->resolve($target, $patterns, $level, [Level::Trace->value, PHP_INT_MAX], $variable, [], $vetoes, $includes));
        }

        return [$lead, $rules, $vetoes, $includes, $this->blocked];
    }

    private function fields(): FieldsExtension
    {
        return $this->extensions->fields ?? throw new \LogicException('Checked with has(Profile::Fields).');
    }

    private function spans(): SpansExtension
    {
        return $this->extensions->spans ?? throw new \LogicException('Checked with has(Profile::Spans).');
    }

    private function has(Profile $profile): bool
    {
        return $this->extensions->has($profile);
    }

    /** Reports syntax of a missing profile; $blocks when dropping it would let records through. */
    private function unsupported(Profile $profile, string $variable, string $text, bool $blocks): void
    {
        $this->d->add(DiagnosticCode::Unsupported, $variable, $text, sprintf(
            'Needs the %s profile, which this configuration does not implement%s.',
            ucfirst($profile->value),
            $blocks ? '; the sink is not built' : '',
        ));
        $this->blocked = $this->blocked || ($blocks && $this->onError !== OnError::Drop);
    }

    /**
     * Records that a filter that keeps records out was dropped: under Block, the sink is not built.
     */
    private function keptOutDropped(): void
    {
        $this->blocked = $this->blocked || $this->onError === OnError::Block;
    }

    /**
     * @return array{?array{int, int}, list<array{string, list<array{bool, string}>, ?array{int, int}}>, list<list<list<Condition>>>, list<Condition>}
     *         lead level range, targets with their directive patterns and level (null = none), vetoes, includes
     */
    private function items(string $directive, string $variable, bool $inGroup): array
    {
        $directive = Scanner::stripComments($directive);

        // Rust's "/regex" suffix: everything after the first top-level "/", taken literally.
        [$directive, $suffix] = PatternParser::splitSuffix($directive);
        if ($suffix !== null && str_contains($suffix, '#')) {
            $this->d->add(DiagnosticCode::InvalidItem, $variable, '/' . $suffix, 'Use a quoted pattern for a regex with "#": ~"#\\d+".');
            $this->keptOutDropped();
            $suffix = null;
        }

        if (!Scanner::balanced($directive)) {
            $this->d->add(DiagnosticCode::Unbalanced, $variable, $directive, 'Brackets or quotes do not balance.');
        }

        $lead = null;
        $entries = [];
        $vetoes = [];
        $includes = [];

        foreach (Scanner::split($directive, ',') as $position => $item) {
            if ($item === '') {
                continue;
            }

            // A line break in a name, or a top-level ":" before whitespace, means a missing "," or ";".
            // Other colons belong to a name: hyper::proto, app:db.
            $top = Scanner::outside($item);
            if (preg_match('/[\r\n]|:(\s|$)/', $top) === 1) {
                $this->d->add(DiagnosticCode::MissingSeparator, $variable, $item, 'Missing "," or ";".');
                continue;
            }

            // "#" is reserved outside quotes: it only starts a comment line.
            $unquoted = preg_replace('/"(?:\\\\.|[^"\\\\])*"/', '', $item) ?? $item;
            if (str_contains($unquoted, '#')) {
                $this->d->add(DiagnosticCode::InvalidItem, $variable, $item, 'Quote a name or value with "#": "app#1", {color="#fff"}.');
                if (str_starts_with($item, '!') || PatternParser::isItem($item)) {
                    $this->keptOutDropped();
                }
                continue;
            }

            // Pattern items, also allowed in groups: "~P" is an include, "!~P" a veto.
            if (PatternParser::isItem($item)) {
                if (!$this->has(Profile::Patterns)) {
                    $this->unsupported(Profile::Patterns, $variable, $item, true);
                    continue;
                }
                if ($this->patterns?->item($item, $variable, $vetoes, $includes) === false) {
                    $this->keptOutDropped();
                }
                continue;
            }

            if (str_starts_with($item, '!')) {
                $veto = $this->veto(substr($item, 1), $item, $variable, $inGroup);
                if ($veto !== null) {
                    $vetoes[] = $veto;
                } else {
                    $this->keptOutDropped();
                }
                continue;
            }

            $eq = Scanner::last($item, '=');

            // The lead: a single bare word in first position is always a level.
            if ($position === 0 && $eq === null && strpbrk($item, '|@[{!~"') === false) {
                $lead = $this->range($item, $item, $variable, 'The first word of a directive must be a level.');
                continue;
            }

            $target = $eq === null ? $item : trim(substr($item, 0, $eq));
            $level = null;
            if ($eq !== null) {
                $level = $this->range(substr($item, $eq + 1), $item, $variable, 'Unknown level after "=".');
                if ($level === null) {
                    continue;
                }
            }

            // Directive patterns: "T~P" or "T!~P" after the names and field blocks.
            $patterns = [];
            [$target, $patternText] = PatternParser::splitTarget($target);
            if ($patternText !== null && !$this->has(Profile::Patterns)) {
                $this->unsupported(Profile::Patterns, $variable, $item, false);
                continue;
            }
            if ($patternText !== null) {
                $patterns = $this->patterns?->parse($patternText, $variable);
                if ($patterns === null) {
                    continue;
                }
            }

            if ($target === '') {
                $this->d->add(DiagnosticCode::InvalidItem, $variable, $item, 'Empty target.');
                continue;
            }

            $entries[] = [$target, $patterns, $level];
        }

        if ($suffix !== null && !$this->has(Profile::Patterns)) {
            $this->unsupported(Profile::Patterns, $variable, '/' . $suffix, true);
        } elseif ($suffix !== null) {
            if ($this->patterns?->suffix($suffix, $variable, $vetoes, $includes) === false) {
                $this->keptOutDropped();
            }
        }

        return [$lead, $entries, $vetoes, $includes];
    }

    /**
     * Parses a level or a level range into a minimum and a ceiling.
     *
     * "info" gives [9, PHP_INT_MAX]; "info..warning" gives [9, 17], the ceiling of warning's band. An
     * unknown name gives E_UNKNOWN_LEVEL; "off" in a range, or a maximum below the minimum, gives
     * E_INVALID_LEVEL_RANGE.
     *
     * @return array{int, int}|null
     */
    private function range(string $text, string $item, string $variable, string $unknown): ?array
    {
        $parts = explode('..', trim($text));
        if (count($parts) === 1) {
            $min = $this->levels->severity($parts[0]);
            if ($min === null) {
                $this->d->add(DiagnosticCode::UnknownLevel, $variable, $item, $unknown);
                return null;
            }
            return [$min, PHP_INT_MAX];
        }
        if (count($parts) !== 2 || trim($parts[0]) === '' || trim($parts[1]) === '') {
            $this->d->add(DiagnosticCode::InvalidLevelRange, $variable, $item, 'A level range is min..max.');
            return null;
        }
        [$min, $max] = array_map(fn(string $name): ?int => $this->levels->severity($name), $parts);
        if ($min === null || $max === null) {
            $this->d->add(DiagnosticCode::UnknownLevel, $variable, $item, $unknown);
            return null;
        }
        if ($min >= Level::Off->value || $max >= Level::Off->value || $max < $min) {
            $this->d->add(DiagnosticCode::InvalidLevelRange, $variable, $item, 'A level range is min..max with min at most max, and without "off".');
            return null;
        }
        return [$min, $this->levels->ceiling($max)];
    }

    /** @return list<list<Condition>>|null */
    private function veto(string $target, string $item, string $variable, bool $inGroup): ?array
    {
        if ($inGroup) {
            $this->d->add(DiagnosticCode::VetoInGroup, $variable, $item, 'Group definitions cannot contain full vetoes; pattern items are allowed.');
            return null;
        }
        if (Scanner::last($target, '=') !== null) {
            $this->d->add(DiagnosticCode::InvalidItem, $variable, $item, 'A veto has no level.');
            return null;
        }

        if (Scanner::first($target, '~') !== null) {
            $this->d->add(DiagnosticCode::InvalidItem, $variable, $item, 'A veto takes no directive pattern: !~P drops matching records from the whole sink.');
            return null;
        }

        [$names, $blocks] = $this->splitFields(trim($target), $variable, true);
        if ($blocks === null) {
            return null;
        }
        if ($names === '' && $blocks === [[]]) {
            $this->d->add(DiagnosticCode::InvalidItem, $variable, $item, 'A veto is "!" followed by channels, a span block, a field block or a combination: !php, !app{uid=1}, ![span].');
            return null;
        }
        if ($names === '') {
            return $blocks;
        }

        // "!a|b" drops those channels; with blocks, only their records that match the blocks.
        $channels = [];
        foreach (Scanner::split($names, '|') as $alt) {
            if ($alt === '') {
                $this->d->add(DiagnosticCode::EmptyName, $variable, $item, 'Empty name between "|".');
                return null;
            }
            if (str_starts_with($alt, '@')) {
                $this->d->add(DiagnosticCode::InvalidItem, $variable, $item, 'A veto names channels, not groups.');
                return null;
            }
            $literal = str_contains($alt, '"');
            if ($literal) {
                if (!str_starts_with($alt, '"') || Scanner::closingQuote($alt, 0) !== strlen($alt) - 1 || strlen($alt) < 3) {
                    $this->d->add(DiagnosticCode::InvalidItem, $variable, $item, 'Quote a whole channel name: "app:db".');
                    return null;
                }
                $alt = Scanner::unquote($alt);
            }
            $channels[] = [$alt, $literal];
        }
        $channel = new ChannelMatch($channels);

        return array_map(static fn(array $conditions): array => [$channel, ...$conditions], $blocks);
    }

    /**
     * @param list<array{bool, string}> $patterns directive patterns, added to every block
     * @param ?array{int, int} $forced level range from "=level", overrides group member levels
     * @param array{int, int} $fallback level range when nothing more specific is given
     * @param array<string, true> $seen
     * @param list<list<list<Condition>>> $vetoes receives pattern items of referenced groups
     * @param list<Condition> $includes receives pattern items of referenced groups
     *
     * @return list<array{?string, list<Condition>, array{int, int}, bool}>
     */
    private function resolve(
        string $target,
        array $patterns,
        ?array $forced,
        array $fallback,
        string $variable,
        array $seen,
        array &$vetoes,
        array &$includes,
    ): array {
        [$names, $blocks] = $this->splitFields($target, $variable);
        if ($blocks === null) {
            return [];
        }
        if ($names === '' && $blocks === [[]]) {
            $this->d->add(DiagnosticCode::InvalidItem, $variable, $target, 'Empty target.');
            return [];
        }

        // T{f=v}~P adds a pattern condition to every block; a target without blocks gets one.
        if ($patterns !== []) {
            $extra = $this->patterns?->conditions($patterns, $variable);
            if ($extra === null) {
                return []; // never widen a rule
            }
            $blocks = array_map(static fn(array $fields): array => [...$fields, ...$extra], $blocks);
        }

        $level = $forced ?? $fallback;

        if ($names === '') {
            return array_map(static fn(array $fields): array => [null, $fields, $level, false], $blocks);
        }

        $out = [];
        foreach (Scanner::split($names, '|') as $alt) {
            if ($alt === '') {
                $this->d->add(DiagnosticCode::EmptyName, $variable, $target, 'Empty name between "|".');
                continue;
            }
            if (!str_starts_with($alt, '@')) {
                $literal = str_contains($alt, '"');
                if ($literal) {
                    if (!str_starts_with($alt, '"') || Scanner::closingQuote($alt, 0) !== strlen($alt) - 1 || strlen($alt) < 3) {
                        $this->d->add(DiagnosticCode::InvalidItem, $variable, $target, 'Quote a whole channel name: "app:db".');
                        continue;
                    }
                    $alt = Scanner::unquote($alt);
                }
                foreach ($blocks as $fields) {
                    $out[] = [$alt, $fields, $level, $literal];
                }
                continue;
            }

            $name = Name::key(substr($alt, 1));
            if (isset($seen[$name])) {
                $this->d->add(DiagnosticCode::RecursiveGroup, $variable, $alt, 'The group contains itself.');
                continue;
            }
            $group = $this->group($name);
            if ($group === null) {
                $this->d->add(DiagnosticCode::UnknownGroup, $variable, $alt, 'No such group.');
                continue;
            }

            [$groupDefault, $members, $groupVetoes, $groupIncludes, $groupBlocked] = $group;
            $this->blocked = $this->blocked || $groupBlocked;
            // Pattern items in a group apply to the sink that references it.
            array_push($vetoes, ...$groupVetoes);
            array_push($includes, ...$groupIncludes);

            foreach ($members as [$member, $memberPatterns, $explicit, $memberVariable]) {
                $resolved = $this->resolve(
                    $member,
                    $memberPatterns,
                    $forced ?? $explicit,
                    $groupDefault ?? $fallback,
                    $memberVariable,
                    $seen + [$name => true],
                    $vetoes,
                    $includes,
                );
                // Every outer block combines with every member block.
                foreach ($resolved as [$channel, $memberFields, $memberLevel, $literal]) {
                    foreach ($blocks as $fields) {
                        $out[] = [$channel, [...$fields, ...$memberFields], $memberLevel, $literal];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Splits the left side of a rule into its names and its blocks.
     *
     * "a|b[request{user=5}]{g, h=~\"re\"}" gives ["a|b", [[span, g, h]]]: one list of conditions,
     * ANDed. No blocks give [[]]; an error gives null.
     *
     * @param bool $inVeto blocks of a veto: dropping one for a missing profile blocks the sink
     *
     * @return array{string, list<list<Condition>>|null}
     */
    private function splitFields(string $target, string $variable, bool $inVeto = false): array
    {
        $fieldText = null;
        $spanText = null;
        $open = Scanner::blockStart($target);
        if ($open !== null && $target[$open] === '{') {
            $fieldText = substr($target, $open + 1, -1);
            $target = rtrim(substr($target, 0, $open));
            $open = Scanner::blockStart($target);
        }
        if ($open !== null && $target[$open] === '[') {
            $spanText = substr($target, $open + 1, -1);
            $target = rtrim(substr($target, 0, $open));
        }
        if (strpbrk($target, '[]{}') !== false) {
            $this->d->add(DiagnosticCode::InvalidFieldBlock, $variable, $target, 'Blocks follow the name, once each: name[span]{field=value}.');
            return ['', null];
        }

        $conditions = [];
        if ($spanText !== null) {
            if (!$this->has(Profile::Spans)) {
                $this->unsupported(Profile::Spans, $variable, '[' . $spanText . ']', $inVeto);
                return ['', null]; // never widen a rule
            }
            $span = $this->span($spanText, $variable);
            if ($span === null) {
                return ['', null];
            }
            $conditions[] = $span;
        }
        if ($fieldText !== null) {
            if (!$this->has(Profile::Fields)) {
                $this->unsupported(Profile::Fields, $variable, '{' . $fieldText . '}', $inVeto);
                return ['', null];
            }
            $filters = $this->filters($fieldText, '{' . $fieldText . '}', $variable);
            if ($filters === null) {
                return ['', null];
            }
            array_push($conditions, ...$filters);
        }

        return [$target, [$conditions]];
    }

    /**
     * Parses a span block: [name], [name{…}] or [{…}] (any span).
     *
     * The name may be a glob or quoted.
     */
    private function span(string $text, string $variable): ?Condition
    {
        $block = '[' . $text . ']';
        $open = Scanner::blockStart($text);
        $head = trim($open !== null && $text[$open] === '{' ? substr($text, 0, $open) : $text);
        $body = [];
        if ($open !== null && $text[$open] === '{') {
            $body = $this->filters(substr($text, $open + 1, -1), $block, $variable);
            if ($body === null) {
                return null;
            }
        } elseif ($head === '') {
            $this->d->add(DiagnosticCode::InvalidFieldBlock, $variable, $block, 'Empty span block.');
            return null;
        }

        $name = $head === '' ? '*' : $head;
        $quoted = str_starts_with($name, '"');
        if (!$quoted && strpbrk($name, '=~|[]{}"') !== false) {
            $this->d->add(DiagnosticCode::InvalidFieldBlock, $variable, $block, str_contains($name, '|')
                ? 'One span per block; repeat the rule for alternatives.'
                : 'A span block holds a span name, then optional {field=value}; record fields follow the block: name[span]{field=value}.');
            return null;
        }
        if (!$quoted && $name !== '*' && !preg_match('/^[A-Za-z0-9_*?][A-Za-z0-9_.:\/*?-]*$/', $name)) {
            $this->d->add(DiagnosticCode::InvalidFieldBlock, $variable, $block, 'Not a span name.');
            return null;
        }

        return $this->spans()->span($quoted ? Scanner::unquote($name) : $name, $body);
    }

    /** @return list<Condition>|null the filters of one {…}; null after a reported error */
    private function filters(string $text, string $target, string $variable): ?array
    {
        $filters = [];
        foreach (Scanner::split($text, ',') as $part) {
            if ($part === '') {
                continue;
            }
            $filter = $this->fields()->filter($part, $variable, $this->d);
            if ($filter === null) {
                return null;
            }
            $filters[] = $filter;
        }
        if ($filters === []) {
            $this->d->add(DiagnosticCode::InvalidFieldBlock, $variable, $target, 'Empty field block.');
            return null;
        }
        return $filters;
    }

    /**
     * @return array{?array{int, int}, list<array{string, list<array{bool, string}>, ?array{int, int}, string}>, list<list<list<Condition>>>, list<Condition>, bool}|null
     */
    private function group(string $name): ?array
    {
        if (array_key_exists($name, $this->parsedGroups)) {
            return $this->parsedGroups[$name];
        }
        $directives = ($this->groups)($name);
        if ($directives === null) {
            return $this->parsedGroups[$name] = null;
        }
        $this->groupDirectives[$name] = $directives;

        $default = null;
        $members = [];
        $vetoes = [];
        $includes = [];
        $outer = $this->blocked;
        $this->blocked = false;
        foreach ($directives as $directive) {
            [$lead, $entries, $directiveVetoes, $directiveIncludes] = $this->items($directive['directive'], $directive['variable'], true);
            if ($lead !== null) {
                $default = $lead;
            }
            foreach ($entries as [$target, $patterns, $level]) {
                $members[] = [$target, $patterns, $level, $directive['variable']];
            }
            array_push($vetoes, ...$directiveVetoes);
            array_push($includes, ...$directiveIncludes);
        }

        $blocked = $this->blocked;
        $this->blocked = $outer;

        return $this->parsedGroups[$name] = [$default, $members, $vetoes, $includes, $blocked];
    }
}
