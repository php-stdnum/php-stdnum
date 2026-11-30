<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Differential;

/**
 * The observation producer, run INSIDE an arm.
 *
 * The load-bearing subtlety, stated because it is what the guards exist to
 * protect: this file is loaded from the RUNNER's tree by absolute path, while
 * every `Stdnum\…` symbol it names resolves through the ARM's autoloader. That is
 * deliberate — a probe taken from the arm could not compare two revisions whose
 * probes differ, and a probe that carried its own copy of the library would
 * compare nothing at all. It is also exactly the arrangement that failed twice
 * before: a symlinked `vendor/` resolved back to HEAD's `src/`, and a `git stash`
 * had nothing to stash, so both arms ran the same code and agreed perfectly.
 *
 * {@see Runner} therefore never trusts the arrangement — it asks each arm where
 * `Registry` actually came from before it reads a single observation.
 */
final class Probe
{
    /** A fixed instant, so a time-dependent type answers identically on both sides. */
    public const NOW = '2026-06-15 12:00:00';

    /** Original observation IDs, when a common-population producer requests them. */
    private static function observedClasses(): ?array
    {
        if (getenv('STDNUM_PROJECT_OBSERVATIONS') !== '1') {
            return null;
        }
        $classes = json_decode((string) file_get_contents((string) getenv('STDNUM_COMMON_CLASSES')), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($classes) || ! array_is_list($classes) || $classes === [] || count(array_unique($classes)) !== count($classes)) {
            throw new \RuntimeException('The observed native class selection is incomplete.');
        }

        return $classes;
    }

    /** Select rows only; every method still executes with its actual full registry. */
    private static function entries(): array
    {
        $classes = self::observedClasses();
        $entries = \Stdnum\Registry\Registry::all();

        return $classes === null ? $entries : array_values(array_filter($entries, static fn (array $entry): bool => in_array($entry['class'], $classes, true)));
    }

    /**
     * Emit one line per (type, input): verdict, the reason or exception, and the
     * canonical form. An escaping throwable is part of the surface — a fix that
     * turns a typed reason into an uncaught error has to show up.
     *
     * @param  list<string>  $corpus
     * @param  resource      $out
     */
    public static function verdictSurface(array $corpus, $out): int
    {
        $now = new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC'));

        $types = [];
        foreach (self::entries() as $entry) {
            $class = $entry['class'];
            if (! method_exists($class, 'check')) {
                continue;
            }
            $wantsNow = false;
            foreach ((new \ReflectionMethod($class, 'check'))->getParameters() as $p) {
                if ($p->getName() === 'now') {
                    $wantsNow = true;
                }
            }
            $types[$class] = $wantsNow;
        }
        ksort($types);

        $n = 0;
        foreach ($types as $class => $wantsNow) {
            foreach ($corpus as $input) {
                $verdict = 'valid';
                $canonical = '';
                $detail = '';
                try {
                    $reason = $wantsNow ? $class::check($input, now: $now) : $class::check($input);
                    if ($reason !== null) {
                        $verdict = 'invalid';
                        $detail = json_encode([
                            $reason::class,
                            $reason instanceof \UnitEnum ? $reason->name : null,
                            $reason instanceof \BackedEnum ? $reason->value : null,
                        ], JSON_THROW_ON_ERROR);
                    } else {
                        $obj = $wantsNow ? $class::tryParse($input, now: $now) : $class::tryParse($input);
                        $canonical = $obj !== null && method_exists($obj, 'compact') ? $obj->compact() : '';
                    }
                } catch (\Throwable $e) {
                    $verdict = 'threw';
                    $detail = $e::class;
                }
                fwrite($out, $class."\t".rawurlencode($input)."\t".$verdict."\t".$detail."\t".rawurlencode($canonical)."\n");
                $n++;
            }
        }

        return $n;
    }

    /**
     * Every type that can format a parsed value, over every input: the outputs of
     * `format()` for each case of its format enum (or of the no-argument form), or
     * `-` when the input does not parse. Exactly one line per (type, input), so the
     * positional comparison stays aligned when a fix moves an input across the
     * parse boundary — the line changes, the stream does not shift.
     *
     * @param  list<string>  $corpus
     * @param  resource      $out
     */
    public static function formatSurface(array $corpus, $out): int
    {
        $now = new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC'));

        $types = [];
        foreach (self::entries() as $entry) {
            $class = $entry['class'];
            if (! method_exists($class, 'tryParse') || ! method_exists($class, 'format')) {
                continue;
            }
            $wantsNow = false;
            foreach ((new \ReflectionMethod($class, 'tryParse'))->getParameters() as $p) {
                if ($p->getName() === 'now') {
                    $wantsNow = true;
                }
            }
            $cases = [null];
            $params = (new \ReflectionMethod($class, 'format'))->getParameters();
            if ($params !== []) {
                $type = $params[0]->getType();
                $names = $type instanceof \ReflectionNamedType ? [$type->getName()] : [];
                $cases = [];
                foreach ($names as $name) {
                    if (enum_exists($name)) {
                        foreach ($name::cases() as $case) {
                            $cases[] = $case;
                        }
                    }
                }
                if ($cases === []) {
                    throw new \RuntimeException("{$class}::format() takes a parameter the probe cannot enumerate");
                }
            }
            $types[$class] = [$wantsNow, $cases];
        }
        ksort($types);

        $n = 0;
        foreach ($types as $class => [$wantsNow, $cases]) {
            foreach ($corpus as $input) {
                try {
                    $obj = $wantsNow ? $class::tryParse($input, now: $now) : $class::tryParse($input);
                } catch (\Throwable $e) {
                    fwrite($out, $class."\t".rawurlencode($input)."\tthrew:".$e::class."\n");
                    $n++;

                    continue;
                }
                $rendered = [];
                if ($obj !== null) {
                    foreach ($cases as $case) {
                        $label = $case === null ? '-' : $case->name;
                        try {
                            $rendered[] = $label.'='.rawurlencode((string) ($case === null ? $obj->format() : $obj->format($case)));
                        } catch (\Throwable $e) {
                            $rendered[] = $label.'!'.$e::class;
                        }
                    }
                }
                fwrite($out, $class."\t".rawurlencode($input)."\t".($obj === null ? '-' : implode(',', $rendered))."\n");
                $n++;
            }
        }

        return $n;
    }

    /**
     * Every scope's RESOLVED SET first — which types a scope even considers, which
     * is the thing a facet change moves — then the ranked candidate list per input.
     *
     * @param  list<string>  $corpus
     * @param  resource      $out
     */
    public static function detectionSurface(array $corpus, $out): int
    {
        $now = new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC'));
        $detector = new \Stdnum\Detection\Detector();

        $scopes = ['everything' => \Stdnum\Detection\Scope::everything()];
        $kinds = \Stdnum\Kind::cases();
        $requested = getenv('STDNUM_COMPARE_KIND_VALUES');
        if ($requested !== false && $requested !== '') {
            $values = json_decode($requested, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($values) || ! array_is_list($values) || $values === []
                || count(array_filter($values, 'is_string')) !== count($values)
                || count(array_unique($values)) !== count($values)) {
                throw new \RuntimeException('The explicit comparison kind population is malformed.');
            }
            $kinds = [];
            foreach ($values as $value) {
                $kind = \Stdnum\Kind::tryFrom($value);
                if ($kind === null) {
                    throw new \RuntimeException('A comparison kind is absent from its actual arm.');
                }
                $kinds[] = $kind;
            }
        }
        foreach ($kinds as $kind) {
            $scopes['kind:'.$kind->value] = \Stdnum\Detection\Scope::kind($kind);
        }

        if (getenv('STDNUM_COMPARE_GLOBAL_SCOPE') === '1') {
            $scopes['global'] = \Stdnum\Detection\Scope::global();
        }

        $n = 0;
        $observed = self::observedClasses();
        foreach ($scopes as $label => $scope) {
            $names = [];
            foreach ($scope->resolve() as $entry) {
                $name = is_array($entry) ? (string) ($entry['class'] ?? json_encode($entry)) : (string) $entry;
                if ($observed === null || in_array($name, $observed, true)) {
                    $names[] = $name;
                }
            }
            sort($names);
            fwrite($out, "RESOLVE\t".$label."\t".count($names)."\t".implode(',', $names)."\n");
            $n++;
        }
        foreach ($scopes as $label => $scope) {
            foreach ($corpus as $input) {
                $rendered = [];
                try {
                    foreach ($detector->detect($input, $scope, $now) as $candidate) {
                        if ($observed !== null && ! in_array($candidate->id, $observed, true)) {
                            continue;
                        }
                        $kinds = array_map(static fn (\Stdnum\Kind $k): string => $k->value, $candidate->kinds);
                        $evidence = array_map(static fn (\Stdnum\Contract\Corroboration $reason): array => [$reason::class, $reason->name, $reason->value], $candidate->corroborations);
                        $rendered[] = $candidate->id.':'.rawurlencode(json_encode([
                            'confidence' => $candidate->confidence(),
                            'name' => $candidate->name,
                            'iso' => $candidate->iso?->value,
                            'scheme' => method_exists($candidate, 'scheme') ? $candidate->scheme()?->value : null,
                            'kind' => $candidate->kind->value,
                            'kinds' => $kinds,
                            'matchedFacet' => $candidate->matchedFacet?->value,
                            'corroborations' => $evidence,
                            'parsed' => $candidate->parsed === null ? null : [$candidate->parsed::class, $candidate->parsed->compact()],
                            'broadScan' => $candidate->broadScan,
                        ], JSON_THROW_ON_ERROR));
                    }
                } catch (\Throwable $e) {
                    $rendered = ['THREW:'.$e::class];
                }
                fwrite($out, $label."\t".rawurlencode($input)."\t".implode(',', $rendered)."\n");
                $n++;
            }
        }

        return $n;
    }
}
