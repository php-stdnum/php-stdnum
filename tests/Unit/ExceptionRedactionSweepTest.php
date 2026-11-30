<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\InvalidReason;
use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;
use Stdnum\Support\Redact;
use Stdnum\Tests\Contract\InvalidInputs;

/*
 * The standing redaction sweep, and the empirical amplification proof (the input
 * bound and redaction together).
 *
 * Repairs the CLASS, not an instance: masking was required but applied nowhere — all
 * 213 exception factories interpolated the raw value into the message and stored
 * it in the public field, so a rejected 10 MB input produced a 10 MB message, a
 * 10 MB field and a 10 MB (string) cast, retained for the exception's lifetime.
 * The base {@see InvalidNumberException} caps the retained field with the shared
 * {@see Redact::label}, and since 2026-11-03 no factory puts the value in its message
 * at all (Privacy and disclosure): consumer applications log messages, and the values are personal
 * identifiers.
 *
 * FOUR leak surfaces were measured; all four are closed. The first three are
 * pinned here, the fourth by tests/Contract/ExceptionTraceTest.php:
 *   1. getMessage()          — CLOSED (no factory message holds any part of the value).
 *   2. the public $value field — CLOSED (base ctor stores Redact::label).
 *   3. (string) $e / __toString — CLOSED (derived from the masked message).
 *   4. getTrace()[…]['args'] under zend.exception_ignore_args=0 — CLOSED since
 *      2026-11-03 (Privacy and disclosure): every frame that holds the input marks it
 *      #[\SensitiveParameter]. Memory stays flat under either setting (below): a
 *      trace holds a refcounted reference, never a copy.
 *
 * The population is derived MECHANICALLY (every Invalid*Exception on disk), so a
 * new type's exception cannot slip in unmasked. Revert-proof: put the value, or its
 * Redact::label preview, back into any one factory's message → that message holds a
 * part of the value → RED.
 */

/**
 * Every concrete Invalid*Exception class, from the filesystem — never a hand list.
 *
 * @return list<class-string<InvalidNumberException>>
 */
function redactionExceptionClasses(): array
{
    $root = dirname(__DIR__, 2).'/src';
    $out = [];
    /** @var SplFileInfo $f */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->getExtension() !== 'php') {
            continue;
        }
        $name = $f->getFilename();
        if (! str_starts_with($name, 'Invalid') || ! str_contains($name, 'Exception')) {
            continue;
        }
        $rel = str_replace($root.'/', '', $f->getPathname());
        $fqcn = 'Stdnum\\'.str_replace(['/', '.php'], ['\\', ''], $rel);
        if (! class_exists($fqcn)) {
            continue;
        }
        $rc = new ReflectionClass($fqcn);
        if ($rc->isAbstract() || ! $rc->isSubclassOf(InvalidNumberException::class)) {
            continue;
        }
        $out[] = $fqcn;
    }
    sort($out);

    return $out;
}

/**
 * The class a method's declared return type names, resolved against the class that
 * declares the method — or null when it names no class (builtin, nullable, union).
 *
 * `self`, `static` and the declaring class's FQCN all name the same class, and
 * which SPELLING reflection reports depends on the PHP version: 8.5 resolves `self`
 * (and `parent`) at compile time, so `: self` reflects as the FQCN on 8.5 and as
 * the literal `self` on 8.3/8.4 — and as `self` on 8.5 too when the method comes
 * from a trait. Comparing the spelling found 214 factories on 8.4 and 0 on 8.5,
 * and only the count pin below noticed.
 */
function redactionReturnedClass(ReflectionMethod $m): ?string
{
    $type = $m->getReturnType();
    if (! $type instanceof ReflectionNamedType || $type->allowsNull() || $type->isBuiltin()) {
        return null;
    }
    $declaring = $m->getDeclaringClass();

    return match (strtolower($type->getName())) {
        'self', 'static' => $declaring->getName(),
        'parent' => ($declaring->getParentClass() ?: null)?->getName(),
        default => ltrim($type->getName(), '\\'),
    };
}

/**
 * The public static factory methods a class declares (the `invalid*` / `national`
 * / `unsupported*` constructors that return a new exception).
 *
 * @param  class-string  $class
 * @return list<ReflectionMethod>
 */
function redactionFactories(string $class): array
{
    $rc = new ReflectionClass($class);
    $out = [];
    foreach ($rc->getMethods(ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_STATIC) as $m) {
        if ($m->getDeclaringClass()->getName() !== $rc->getName()) {
            continue;
        }
        if (strcasecmp((string) redactionReturnedClass($m), $rc->getName()) !== 0) {
            continue;
        }
        $out[] = $m;
    }

    return $out;
}

/** Invoke a factory with a giant first arg and minimal fillers for the rest. */
function redactionInvokeFactory(ReflectionMethod $m, string $giant): InvalidNumberException
{
    $args = [];
    foreach ($m->getParameters() as $idx => $p) {
        if ($idx === 0) {
            $args[] = $giant;

            continue;
        }
        if ($p->isOptional()) {
            break;
        }
        $type = (string) $p->getType();
        if ($type === 'string') {
            $args[] = 'X';
        } elseif (is_a($type, InvalidReason::class, true)) {
            $args[] = GenericInvalidReason::InvalidFormat;
        } else {
            $args[] = null;
        }
    }

    /** @var InvalidNumberException $e */
    $e = $m->invokeArgs(null, $args);

    return $e;
}

it('every exception factory masks the value in its message, field and __toString', function (): void {
    $classes = redactionExceptionClasses();
    expect($classes)->toHaveCount(count(\Stdnum\Registry\Registry::all()));

    $giant = str_repeat('7', 1_000_000);      // 1 MB, distinctive char, >> the 128 bound
    $run = str_repeat('7', 500);              // a run no masked surface may contain

    $factoryCount = 0;
    $violations = [];
    foreach ($classes as $class) {
        foreach (redactionFactories($class) as $m) {
            $factoryCount++;
            $e = redactionInvokeFactory($m, $giant);

            $message = $e->getMessage();
            $string = (string) $e;

            if (strlen($message) > 4096) {
                $violations[] = sprintf('%s::%s message is %d bytes (raw value leaked)', $class, $m->getName(), strlen($message));
            }
            if (strlen($e->value) > 256) {
                $violations[] = sprintf('%s::%s $value field is %d bytes (raw value retained)', $class, $m->getName(), strlen($e->value));
            }
            if (str_contains($message, $run) || str_contains($string, $run)) {
                $violations[] = sprintf('%s::%s surface contains the raw value verbatim', $class, $m->getName());
            }
            // The value is a run of 7s, so any part of it — its Redact::label preview
            // included — is a run of 7s; four of them in a message are a leak. (Searching the
            // 1 MB value's every window instead took 30 s over the 229 factories, which
            // lengthened every mutant's timeout.)
            if (str_contains($message, '7777')) {
                $violations[] = sprintf('%s::%s message holds a part of the value (its preview)', $class, $m->getName());
            }
            $ordinary = redactionInvokeFactory($m, '7319482650137');
            if (InvalidInputs::leak($ordinary->getMessage(), '7319482650137') !== null) {
                $violations[] = sprintf('%s::%s message holds an ordinary-length value', $class, $m->getName());
            }
        }
    }

    // The whole factory population is swept, not a shrunk subset: every public static
    // method an exception class declares is a factory returning that class, so the
    // return-type filter above must not have skipped any of them.
    $declared = 0;
    foreach ($classes as $class) {
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_STATIC) as $method) {
            $declared += $method->getDeclaringClass()->getName() === $class ? 1 : 0;
        }
    }
    expect($factoryCount)->toBe($declared)->and($factoryCount)->toBeGreaterThan(count($classes));
    expect($violations)->toBe([], "Unmasked exception surfaces:\n".implode("\n", $violations));
});

it('keeps a short value verbatim and collapses an over-length one (Redact::label)', function (): void {
    // The mechanism a reverted fix relies on. A short value is untouched (so no
    // diagnostic loses information); an over-length value is collapsed.
    expect(Redact::label('ATU85936587'))->toBe('ATU85936587')
        ->and(Redact::label(str_repeat('9', 128)))->toBe(str_repeat('9', 128))
        ->and(Redact::label(str_repeat('9', 1_000_000)))->toBe('99999999…99999999 (len 1000000)')
        ->and(strlen(Redact::label(str_repeat('9', 10_000_000))))->toBeLessThan(64);
});

it('an over-length input allocates no derived copy — peak memory stays flat', function (int $size): void {
    // The empirical amplification proof. Pre-fix, every per-type path turned a
    // 10 MB input into ~15 MB of derived copies (2.5x peak). With the
    // bound (no normalise) AND masking (no 10 MB message), the marginal cost is ~0.
    // Revert-proof BOTH ways: neuter InputBound::exceeds → normalisation copies →
    // RED; put the raw value back into a message → the guard's own invalidLength
    // message is $size bytes → RED.
    $types = [\Stdnum\AT\Vat::class, \Stdnum\RO\Cnp\Cnp::class, \Stdnum\PL\Pesel\Pesel::class, \Stdnum\FR\Nir::class];

    // Warm up (autoload + JIT) on a short input so first-call noise is excluded.
    foreach ($types as $t) {
        $t::isValid('123');
    }
    \Stdnum\Stdnum::detect('123', Scope::everything());

    // Letters, spaces and dashes: every type's normalisation (separator strip,
    // upper-casing) must copy this string, so a missing bound shows up as a copy.
    // An all-digit input forces no copy and could not show it.
    $input = str_repeat('a 7-', intdiv($size, 4));
    $budget = 1_048_576;   // 1 MB of slack; a real amplification is $size bytes

    foreach ($types as $t) {
        memory_reset_peak_usage();
        $before = memory_get_peak_usage();
        $t::isValid($input);
        $delta = memory_get_peak_usage() - $before;
        expect($delta)->toBeLessThan($budget, sprintf('%s amplified a %d-byte input by %d bytes', $t, $size, $delta));
    }

    memory_reset_peak_usage();
    $before = memory_get_peak_usage();
    \Stdnum\Stdnum::detect($input, Scope::everything());
    $delta = memory_get_peak_usage() - $before;
    expect($delta)->toBeLessThan($budget, sprintf('detect() amplified a %d-byte input by %d bytes', $size, $delta));
})->with(['2 MB' => [2_000_000], '10 MB' => [10_000_000]]);

it('the leak surfaces stay closed and memory flat even under zend.exception_ignore_args=0', function (): void {
    // Surfaces 1-3 do not depend on the INI, and there is NO amplification under
    // either setting — a trace (surface 4, Privacy and disclosure) holds a refcounted reference,
    // never a copy. This pins that guarantee; ExceptionTraceTest pins that the trace
    // holds no part of the input.
    $old = ini_get('zend.exception_ignore_args');
    ini_set('zend.exception_ignore_args', '0');

    try {
        $input = str_repeat('a 7-', 1_250_000);   // 5 MB that normalisation must copy
        $e = null;

        memory_reset_peak_usage();
        $before = memory_get_peak_usage();
        try {
            \Stdnum\AT\Vat::parse($input);
        } catch (\Stdnum\AT\InvalidVatException $caught) {
            $e = $caught;
        }
        $delta = memory_get_peak_usage() - $before;

        expect($e)->not->toBeNull()
            ->and(strlen($e->getMessage()))->toBeLessThan(4096)   // surface 1 closed
            ->and(strlen($e->value))->toBeLessThan(256)           // surface 2 closed
            ->and($delta)->toBeLessThan(1_048_576);               // exposure-only, no copy
    } finally {
        ini_set('zend.exception_ignore_args', $old === false ? '1' : $old);
    }
});
