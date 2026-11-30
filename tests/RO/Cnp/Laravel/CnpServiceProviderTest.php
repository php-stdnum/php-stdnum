<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\RO\Cnp\Laravel\CnpRule;
use Stdnum\RO\Cnp\Laravel\CnpServiceProvider;

/*
 * The string rule `cnp` through Laravel's real validator (illuminate/validation, a
 * dev dependency): the provider registers the rule with the Validator facade, and
 * the message a failing value shows is the one Laravel's message pipeline builds.
 * Laravel uses the message passed to Validator::extend() only when the application
 * defines none (inline, `validation.custom.<attribute>.cnp`, `validation.cnp`);
 * without it, the pipeline falls back to the bare key "validation.cnp".
 */

beforeEach(function (): void {
    if (! class_exists(Factory::class)) {
        $this->markTestSkipped('illuminate/validation is not installed; the string-rule tests need the real validator.');
    }
});

afterEach(function (): void {
    if (class_exists(Facade::class)) {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
    }
});

/** A validator factory with the provider booted against it, as a Laravel application has. */
function laravelValidation(array $lines = []): Factory
{
    $container = new Container();
    $translator = new Translator(new ArrayLoader(), 'en');
    $translator->addLines($lines, 'en');
    $factory = new Factory($translator, $container);
    $container->instance('validator', $factory);
    // The facade caches the instance it resolved; a second application must not reach the first one's factory.
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($container);
    (new CnpServiceProvider($container))->boot();

    return $factory;
}

function cnpMessage(Factory $validation, string $value, string $rule, array $messages = []): string
{
    return $validation->make(['cnp' => $value], ['cnp' => $rule], $messages)->errors()->first('cnp');
}

it('protects the wildcard-expanded attribute on all CNP rule callbacks', function (): void {
    $validator = laravelValidation()->make(
        ['identifiers' => ['sample-key' => 'invalid']],
        ['identifiers.*' => ['cnp']],
    );
    expect($validator->errors()->has('identifiers.sample-key'))->toBeTrue();

    foreach ([[new CnpRule(), 'validate'], $validator->extensions['cnp'], $validator->replacers['cnp']] as $callback) {
        $attribute = new ReflectionParameter($callback, 'attribute');
        expect($attribute->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
});

it('shows a readable message, not the key validation.cnp, when the string rule fails', function (): void {
    expect(cnpMessage(laravelValidation(), '1850314011233', 'required|cnp'))
        ->toBe('The cnp must be a valid CNP.');
});

it('names what a tagged form requires in its message', function (string $rule, Closure $value, string $message): void {
    expect(cnpMessage(laravelValidation(), $value(), $rule))->toBe($message);
})->with([
    'adult, failed by a 5-year-old' => ['cnp:adult', fn () => Cnp::fake(minAge: 5, maxAge: 5, seed: 3)->value, 'The cnp must be a valid CNP that encodes an age of at least 18.'],
    'minor, failed by a 40-year-old' => ['cnp:minor', fn () => Cnp::fake(minAge: 40, maxAge: 40, seed: 3)->value, 'The cnp must be a valid CNP that encodes an age of at most 17.'],
    'female, failed by a male' => ['cnp:female', fn () => Cnp::fake(gender: Gender::Male, minAge: 30, maxAge: 30, seed: 3)->value, 'The cnp must be a valid CNP that encodes a female.'],
    'adult and male, failed by an invalid value' => ['cnp:adult,male', fn () => '1850314011233', 'The cnp must be a valid CNP that encodes a male and an age of at least 18.'],
    'a compatibility spelling' => ['cnp:no-nif', fn () => '1850314011233', 'The cnp must be a valid CNP.'],
]);

it('leaves a message the application defines as the application wrote it', function (): void {
    expect(cnpMessage(laravelValidation(['validation.cnp' => 'Bad :attribute.']), '1850314011233', 'cnp:adult'))->toBe('Bad cnp.')
        ->and(cnpMessage(laravelValidation(['validation.custom.cnp.cnp' => 'Custom :attribute.']), '1850314011233', 'cnp'))->toBe('Custom cnp.')
        ->and(cnpMessage(laravelValidation(), '1850314011233', 'cnp', ['cnp.cnp' => 'Inline :attribute.']))->toBe('Inline cnp.');
});

it('fills :requirement in a message the application defines', function (): void {
    expect(cnpMessage(laravelValidation(['validation.cnp' => 'Needs :requirement.']), '1850314011233', 'cnp:female'))
        ->toBe('Needs a valid CNP that encodes a female.');
});

it('passes a valid CNP, plain and tagged', function (): void {
    $validation = laravelValidation();
    $adultMale = Cnp::fake(gender: Gender::Male, minAge: 30, maxAge: 30, seed: 5)->value;

    expect($validation->make(['cnp' => $adultMale], ['cnp' => 'required|cnp:'])->passes())->toBeTrue()
        ->and($validation->make(['cnp' => $adultMale], ['cnp' => 'required|cnp'])->passes())->toBeTrue()
        ->and($validation->make(['cnp' => $adultMale], ['cnp' => 'cnp:adult,male'])->passes())->toBeTrue();
});
