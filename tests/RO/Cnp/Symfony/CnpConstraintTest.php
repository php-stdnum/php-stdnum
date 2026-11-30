<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\RO\Cnp\Symfony\CnpConstraint;
use Stdnum\RO\Cnp\Symfony\CnpConstraintValidator;

/*
 * Tests in this file load Stdnum\RO\Cnp\Symfony\CnpConstraint which
 * extends Symfony\Component\Validator\Constraint. Because the package
 * `suggest`s symfony/validator and only declares it in `require-dev`,
 * each test skips gracefully when the base class is absent.
 */

beforeEach(function (): void {
    if (!class_exists(\Symfony\Component\Validator\Constraint::class)) {
        $this->markTestSkipped('Symfony Validator not installed; Symfony tests skipped.');
    }
});

it('has sane defaults', function (): void {
    $c = new CnpConstraint();
    expect($c->minAge)->toBeNull()
        ->and($c->maxAge)->toBeNull()
        ->and($c->gender)->toBeNull()
        ->and($c->now)->toBeNull();
});

it('propagates constructor args', function (): void {
    $now = new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC'));
    $c = new CnpConstraint(
        minAge: 18,
        maxAge: 99,
        gender: Gender::Female,
        now: $now,
    );
    expect($c->minAge)->toBe(18)
        ->and($c->maxAge)->toBe(99)
        ->and($c->gender)->toBe(Gender::Female)
        ->and($c->now)->toBe($now);
});

it('targets properties by default', function (): void {
    $c = new CnpConstraint();
    expect($c->getTargets())->toBe(\Symfony\Component\Validator\Constraint::PROPERTY_CONSTRAINT);
});

it('declares Attribute targets PROPERTY and PARAMETER', function (): void {
    $r = new ReflectionClass(CnpConstraint::class);
    $attrs = $r->getAttributes(Attribute::class);
    expect($attrs)->toHaveCount(1);
    $flag = $attrs[0]->getArguments()[0] ?? 0;
    expect($flag)->toBe(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER);
});

it('extends Symfony Constraint', function (): void {
    expect(new CnpConstraint())->toBeInstanceOf(\Symfony\Component\Validator\Constraint::class);
});

it('uses CnpConstraintValidator by default', function (): void {
    $c = new CnpConstraint();
    expect($c->validatedBy())->toBe(CnpConstraintValidator::class);
});
