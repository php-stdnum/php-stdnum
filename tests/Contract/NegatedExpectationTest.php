<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

/*
 * Pest runs the positive expectation and passes the negated one when it fails. A negation
 * with several parts therefore passes as soon as one part is missing, and a leaked fragment
 * goes unnoticed next to an absent one. A message given to toContain() is one more part.
 * toThrow() compares any name that is not a class with the message, so a negation with an
 * interface or a misspelled class passes for almost every exception.
 */

/** @return list<int> Lines with a negated expectation that a single part can satisfy. */
function weakNegations(string $source): array
{
    $parsed = (new ParserFactory())->createForHostVersion()->parse($source) ?? [];
    $nodes = (new NodeTraverser(new NameResolver()))->traverse($parsed);
    $lines = [];
    foreach ((new NodeFinder())->findInstanceOf($nodes, MethodCall::class) as $call) {
        $negation = $call->var->name ?? null;
        $first = $call->args[0] ?? null;
        if (! $negation instanceof Identifier || $negation->name !== 'not' || ! $call->name instanceof Identifier || ! $first instanceof Arg) {
            continue;
        }
        $weak = match ($call->name->name) {
            'toContain', 'toContainEqual' => count($call->args) > 1 || $first->unpack,
            'toHaveProperties', 'toMatchArray', 'toMatchObject' => ! $first->value instanceof Array_ || count($first->value->items) !== 1,
            'toThrow' => $first->value instanceof ClassConstFetch && $first->value->class instanceof Name && ! class_exists($first->value->class->toString()),
            default => false,
        };
        if ($weak) {
            $lines[] = $call->name->getStartLine();
        }
    }

    return $lines;
}

it('checks every part of a negated expectation on its own', function (): void {
    $root = dirname(__DIR__);
    $read = 0;
    $weak = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $source = $file->getExtension() === 'php' ? (string) file_get_contents($file->getPathname()) : '';
        // Parse only the files that negate one of these calls.
        if (preg_match('/->\s*not\b(?:\(\))?\s*->\s*(?:toContain|toContainEqual|toHaveProperties|toMatchArray|toMatchObject|toThrow)\b/', $source) !== 1) {
            continue;
        }
        $read++;
        foreach (weakNegations($source) as $line) {
            $weak[] = substr($file->getPathname(), strlen($root) + 1).':'.$line;
        }
    }

    expect($read)->toBeGreaterThan(100)
        ->and($weak)->toBe([], 'Write one negated expectation per part, or assert the result itself: '.implode(', ', $weak));
});

it('recognises the negations that a single part can satisfy', function (string $call, bool $weak): void {
    expect(weakNegations('<?php expect($value)'.$call.';'))->toBe($weak ? [1] : []);
})->with([
    'two needles' => ["->not->toContain('a', 'b')", true],
    'two needles after not()' => ["->not()->toContain('a', 'b')", true],
    'two needles for each item' => ["->each->not->toContain('a', 'b')", true],
    'unpacked needles' => ['->not->toContain(...$parts)', true],
    'two equal needles' => ['->not->toContainEqual($a, $b)', true],
    'several properties' => ["->not->toHaveProperties(['a', 'b'])", true],
    'several array members' => ["->not->toMatchArray(['a' => 1, 'b' => 2])", true],
    'computed object members' => ['->not->toMatchObject($members)', true],
    'an interface that is thrown' => ['->not->toThrow(Throwable::class)', true],
    'a misspelled class that is thrown' => ['->not->toThrow(LogicExcepton::class)', true],
    'one needle at a time' => ["->not->toContain('a')->not->toContain('b')", false],
    'a positive list' => ["->toContain('a', 'b')", false],
    'one property' => ["->not->toHaveProperties(['a'])", false],
    'keys, which Pest negates one by one' => ["->not->toHaveKeys(['a', 'b'])", false],
    'a class that is thrown' => ['->not->toThrow(LogicException::class)', false],
]);

it('is needed while Pest accepts a negation with one missing part', function (): void {
    // The chains are split so that the check above does not report them. If a Pest upgrade
    // makes these two calls fail, that check is no longer needed.
    $text = expect('one leaked part')->not;
    $text->toContain('leaked', 'absent');
    $call = expect(static fn () => throw new LogicException('not caught'))->not;
    $call->toThrow(Throwable::class);
});
