<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Localization\BundledLocales;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Vat;
use Stdnum\Symfony\Form\Type\IdentifierType;
use Stdnum\Symfony\Serializer\IdentifierNormalizer;
use Stdnum\Symfony\Serializer\IdentifierSerializationException;
use Stdnum\Symfony\Validator\Identifier;
use Stdnum\Symfony\Validator\IdentifierValidator;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;

function standaloneValidationTranslator(string $locale): Translator
{
    $translator = new Translator($locale);
    $translator->addLoader('xlf', new XliffFileLoader());
    $translator->addLoader('array', new ArrayLoader());
    foreach (array_keys(BundledLocales::FILES) as $language) {
        $translator->addResource('xlf', dirname(__DIR__, 2).'/src/Symfony/translations/validators.'.$language.'.xlf', $language, 'validators');
    }

    return $translator;
}

it('renders each bundled catalogue through the Symfony validator and honors overrides', function (string $locale): void {
    $translator = standaloneValidationTranslator($locale);
    $validator = Validation::createValidatorBuilder()->setTranslator($translator)->setTranslationDomain('validators')->getValidator();
    $catalogue = require BundledLocales::FILES[$locale];
    $constraint = new Identifier(type: 'ro.cnp');
    $input = 'synthetic-canary';
    expect((string) $validator->validate($input, $constraint)[0]->getMessage())->toBe($catalogue['plain_invalid_format']);
    $translator->addResource('array', ['The identifier has an invalid format.' => 'App.'], $locale, 'validators');
    expect((string) $validator->validate($input, $constraint)[0]->getMessage())->toBe('App.');
})->with(fn (): array => array_keys(BundledLocales::FILES));

it('uses the original English phrase keys when only the Validator builder has a translator', function (): void {
    $translator = standaloneValidationTranslator('en');
    $cases = [
        'The identifier has an invalid format.' => ['ro.vat', 'bad', 'invalid_format'],
        'The identifier has an invalid length.' => ['ro.vat', '1', 'invalid_length'],
        'The identifier has an invalid checksum.' => ['ro.vat', '11111111', 'invalid_checksum'],
        'The identifier has an invalid date.' => ['ro.cnp', '1851314121230', 'invalid_date'],
        'The identifier has an invalid component.' => ['ro.cnp', '1850314001230', 'invalid_county'],
        'This identifier belongs to an unsupported identifier class.' => ['lt.asmens_kodas', '99912310997', 'unsupported_identifier_class'],
        'The identifier input exceeds the inspection limit.' => ['ro.vat', str_repeat('x', 129), 'input_too_large'],
        'The value must be a string or a matching identifier object.' => ['ro.vat', false, 'invalid_type'],
        'The identifier object has the wrong registered type.' => ['ro.cnp', new Vat('11111110'), 'wrong_identifier_type'],
    ];
    $app = ['stdnum.invalid_checksum' => 'Named override.'];
    foreach ($cases as $phrase => [, , $code]) {
        $app[$phrase] = 'Legacy '.$code;
    }
    $translator->addResource('array', $app, 'en', 'validators');
    $validator = Validation::createValidatorBuilder()->setTranslator($translator)->getValidator();
    foreach ($cases as [$type, $input, $code]) {
        $violation = $validator->validate($input, new Identifier(type: $type, now: IdentifierSamples::now()))[0];
        expect($violation->getCode())->toBe($code)
            ->and((string) $violation->getMessage())->toBe('Legacy '.$code);
    }
});

it('keeps Form refusal messages neutral and preserves field parameters and host metadata', function (): void {
    $translator = standaloneValidationTranslator('ro');
    $translator->addResource('array', ['field.message' => 'Field {{ label }}.'], 'ro', 'validators');
    $validator = Validation::createValidatorBuilder()->setTranslator($translator)->setTranslationDomain('validators')->getValidator();
    $factory = Forms::createFormFactoryBuilder()->addExtension(new ValidatorExtension($validator))->getFormFactory();
    $input = str_repeat('x', 129);
    foreach ([false, true] as $custom) {
        $options = ['identifier_type' => 'ro.vat'];
        if ($custom) {
            $options['invalid_message'] = 'field.message';
            $options['invalid_message_parameters'] = ['{{ label }}' => 'A'];
        }
        $form = $factory->create(IdentifierType::class, options: $options);
        $form->submit($input);
        $error = $form->getErrors()[0];
        expect($error->getMessage())->toBe($custom ? 'Field A.' : 'Identificatorul nu a putut fi validat.')
            ->and($error->getCause()->getInvalidValue())->toBe($input)
            ->and($error->getCause()->getParameters())->toHaveKey('{{ value }}');
    }
    $translator->addResource('array', ['The value is not a valid identifier.' => 'Legacy Form.'], 'ro', 'validators');
    $form = $factory->create(IdentifierType::class, options: ['identifier_type' => 'ro.vat']);
    $form->submit($input);
    expect($form->getErrors()[0]->getMessage())->toBe('Legacy Form.');
});

it('keeps Serializer lookup specific and follows a switching application-only locale', function (): void {
    $translator = standaloneValidationTranslator('zz');
    $translator->setFallbackLocales(['en']);
    $translator->addResource('array', ['stdnum.invalid_checksum' => 'Application.', 'Application.' => 'Unexpected second translation.'], 'zz', 'validators');
    $translator->addResource('array', ['stdnum.types.ro.cnp.invalid_checksum' => 'Type fallback.'], 'en', 'validators');
    $normalizer = new IdentifierNormalizer(translator: $translator);
    $bad = IdentifierSamples::all()[Cnp::class]['invalid'];
    foreach (['zz', 'en', 'zz'] as $locale) {
        $translator->setLocale($locale);
        $message = $locale === 'zz' ? 'Application.' : 'The identifier has an invalid checksum.';
        expect(fn () => $normalizer->denormalize('11111111', Vat::class))->toThrow(IdentifierSerializationException::class, $message)
            ->and(fn () => $normalizer->denormalize($bad, Cnp::class))->toThrow(IdentifierSerializationException::class, 'Type fallback.');
    }
});

it('retains the legacy refusal wording on literal paths with no usable catalogue', function (): void {
    $input = str_repeat('x', 129);
    $validator = Validation::createValidator();
    $failure = $validator->validate($input, new Identifier(type: 'ro.cnp'))[0];
    expect((string) $failure->getMessage())->toBe('The identifier input exceeds the inspection limit.')
        ->and($failure->getCode())->toBe('input_too_large')
        ->and($failure->getInvalidValue())->toBeNull();
    $factory = Forms::createFormFactoryBuilder()->addExtension(new ValidatorExtension($validator))->getFormFactory();
    $form = $factory->create(IdentifierType::class, options: ['identifier_type' => 'ro.vat']);
    $form->submit($input);
    expect($form->getErrors()[0]->getMessage())->toBe('The value is not a valid identifier.');
});

it('translates personal requirements through Symfony phrase and named lookups', function (string $locale): void {
    $translator = standaloneValidationTranslator($locale);
    $factory = new ConstraintValidatorFactory([IdentifierValidator::class => new IdentifierValidator(translator: $translator)]);
    $builder = Validation::createValidatorBuilder()->setTranslator($translator)->setTranslationDomain('validators');
    $standalone = $builder->getValidator();
    $injected = $builder->setConstraintValidatorFactory($factory)->getValidator();
    $catalogue = require BundledLocales::FILES[$locale];
    $requirements = new Stdnum\Semantic\PersonalRequirements(new DateTimeImmutable('2023-02-28'), minAge: 23);
    $rule = new Identifier('pl.pesel', requirements: $requirements);
    $optional = new Identifier('fi.hetu', ['allowArtificial' => true], requirements: $requirements);
    foreach ([$standalone, $injected] as $validator) {
        expect($validator->validate('00222901536', $rule)[0]->getMessage())->toBe($catalogue['plain_requirement_mismatch'])
            ->and($validator->validate('131052-900W', $optional)[0]->getMessage())->toBe($catalogue['plain_requirement_unavailable']);
    }
})->with(fn (): array => array_keys(BundledLocales::FILES));

it('uses English requirement aliases on the builder and named overrides with an injected translator', function (): void {
    $translator = standaloneValidationTranslator('ro');
    $translator->addResource('array', [
        'The identifier does not meet the requirement.' => 'Phrase A.',
        'The identifier does not provide enough information to determine whether the requirement is met.' => 'Phrase B.',
        'stdnum.requirement_mismatch' => 'Named A.',
        'stdnum.requirement_unavailable' => 'Named B.',
        'stdnum.types.fi.hetu.requirement_unavailable' => 'Specific B.',
    ], 'ro', 'validators');
    $factory = new ConstraintValidatorFactory([IdentifierValidator::class => new IdentifierValidator(translator: $translator)]);
    $builder = Validation::createValidatorBuilder()->setTranslator($translator);
    $standalone = $builder->getValidator();
    $injected = $builder->setConstraintValidatorFactory($factory)->getValidator();
    $policy = new Stdnum\Semantic\PersonalRequirements(new DateTimeImmutable('2023-02-28'), minAge: 23);
    $mismatch = new Identifier('pl.pesel', requirements: $policy);
    $unavailable = new Identifier('fi.hetu', ['allowArtificial' => true], requirements: $policy);
    expect($standalone->validate('00222901536', $mismatch)[0]->getMessage())->toBe('Phrase A.')
        ->and($standalone->validate('131052-900W', $unavailable)[0]->getMessage())->toBe('Phrase B.')
        ->and($injected->validate('00222901536', $mismatch)[0]->getMessage())->toBe('Named A.')
        ->and($injected->validate('131052-900W', $unavailable)[0]->getMessage())->toBe('Specific B.');
});
