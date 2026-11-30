<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Integration\IdentifierCodec;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\CnpFormat;
use Stdnum\Symfony\DependencyInjection\StdnumExtension;
use Stdnum\Symfony\Form\DataTransformer\IdentifierToStringTransformer;
use Stdnum\Symfony\Form\Type\IdentifierType;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Validation;

beforeEach(function (): void {
    if (! class_exists(Forms::class)) {
        $this->markTestSkipped('Optional Symfony Form component is absent.');
    }
});

function identifierFormFactory(): \Symfony\Component\Form\FormFactoryInterface
{
    return Forms::createFormFactoryBuilder()
        ->addExtension(new ValidatorExtension(Validation::createValidator()))
        ->getFormFactory();
}

it('covers exactly every registered type in the Form population', function (): void {
    expect(array_keys(IdentifierSamples::all()))->toEqualCanonicalizing(array_column(Registry::all(), 'class'));
});

it('submits and edits every registered type through real Forms without a container', function (string $class, array $sample): void {
    $options = ['identifier_type' => Registry::idFor($class), 'identifier_now' => IdentifierSamples::now()];
    $factory = identifierFormFactory();
    $form = $factory->create(IdentifierType::class, null, $options);
    expect($form->createView()->vars['value'])->toBe('')
        ->and($form->getConfig()->getOption('trim'))->toBeFalse()
        ->and($form->getConfig()->getOption('constraints'))->toBe([])
        ->and($form->getConfig()->getViewTransformers())->toHaveCount(1);
    $form->submit($sample['normalized']);
    expect($form->isSynchronized())->toBeTrue()
        ->and($form->isValid())->toBeTrue()
        ->and($form->getData()::class)->toBe($class)
        ->and($form->getData()->compact())->toBe($sample['canonical'])
        ->and($form->createView()->vars['value'])->toBe($sample['canonical']);
    $object = (new IdentifierCodec($class, now: IdentifierSamples::now()))->parse($sample['valid']);
    $model = $factory->create(IdentifierType::class, $object, $options);
    expect($model->createView()->vars['value'])->toBe($sample['canonical']);
    $invalid = $factory->create(IdentifierType::class, null, $options);
    $invalid->submit($sample['invalid']);
    expect($invalid->isSynchronized())->toBeFalse()
        ->and($invalid->isValid())->toBeFalse()
        ->and($invalid->getErrors())->toHaveCount(1)
        ->and($invalid->createView()->vars['value'])->toBe($sample['invalid'])
        ->and($invalid->getErrors()[0]->getMessage())->toBe('The value is not a valid identifier.')
        ->and($invalid->getTransformationFailure()->getPrevious()->getPrevious())->toBeNull()
        ->and($invalid->getTransformationFailure()->getMessage())->not->toContain($sample['invalid']);
})->with(function (): iterable {
    $labels = IdentifierSamples::selectorLabels();
    foreach (IdentifierSamples::all() as $class => $sample) {
        yield $labels[$class] => [$class, $sample];
    }
});

it('leaves empty fields nullable and composes normal server requiredness and groups', function (): void {
    $factory = identifierFormFactory();
    foreach ([null, ''] as $input) {
        foreach ([false, true] as $htmlRequired) {
            $form = $factory->create(IdentifierType::class, options: ['identifier_type' => 'ro.vat', 'required' => $htmlRequired]);
            $form->submit($input);
            expect($form->isValid())->toBeTrue()->and($form->getData())->toBeNull();
        }
        foreach ([new NotBlank(), new NotNull()] as $constraint) {
            $form = $factory->create(IdentifierType::class, options: ['identifier_type' => 'ro.vat', 'constraints' => [$constraint]]);
            $form->submit($input);
            expect($form->isValid())->toBeFalse()->and($form->getErrors())->toHaveCount(1);
        }
    }
    foreach (['Default' => true, 'registration' => false] as $group => $valid) {
        $form = $factory->create(IdentifierType::class, options: [
            'identifier_type' => 'ro.vat', 'validation_groups' => [$group],
            'constraints' => [new NotBlank(groups: ['registration'])],
        ]);
        $form->submit('');
        expect($form->isValid())->toBe($valid);
    }
});

it('preserves invalid whitespace exactly instead of trimming before native parsing', function (): void {
    $form = identifierFormFactory()->create(IdentifierType::class, options: ['identifier_type' => 'ro.cnp']);
    $form->submit(' 1850327414660 ');
    expect($form->isValid())->toBeFalse()
        ->and($form->createView()->vars['value'])->toBe(' 1850327414660 ');
});

it('uses an immutable transformer per field and only native nonmasking lossless formats', function (): void {
    $factory = identifierFormFactory();
    $cnp = new Cnp('1850327414665', IdentifierSamples::now());
    $first = $factory->create(IdentifierType::class, $cnp, ['identifier_type' => 'ro.cnp', 'identifier_format' => CnpFormat::Separated]);
    $second = $factory->create(IdentifierType::class, options: ['identifier_type' => 'ro.vat']);
    expect($first->getConfig()->getViewTransformers()[0])->not->toBe($second->getConfig()->getViewTransformers()[0])
        ->and((new ReflectionClass(IdentifierToStringTransformer::class))->isReadOnly())->toBeTrue()
        ->and($first->createView()->vars['value'])->toBe('1 85 03 27 41 466 5');
    $first->submit($first->createView()->vars['value']);
    expect($first->isValid())->toBeTrue()->and($first->getData()->compact())->toBe('1850327414665');
    expect(fn () => $factory->create(IdentifierType::class, options: ['identifier_type' => 'ro.cnp', 'identifier_format' => CnpFormat::Masked]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $factory->create(IdentifierType::class, options: ['identifier_type' => 'ro.vat', 'identifier_format' => CnpFormat::Raw]))->toThrow(InvalidArgumentException::class);
});

it('validates parser options and forwards all exceptional and reference clock seams in Forms', function (): void {
    $factory = identifierFormFactory();
    $count = 0;
    foreach (IdentifierSamples::exceptional() as $sample) {
        $form = $factory->create(IdentifierType::class, options: [
            'identifier_type' => $sample['class'], 'identifier_options' => $sample['options'], 'identifier_now' => IdentifierSamples::now(),
        ]);
        $form->submit($sample['value']);
        expect($form->isValid())->toBeTrue()->and($form->getData()->compact())->toBe($sample['canonical']);
        $count++;
    }
    expect($count)->toBe(22);
    $count = 0;
    foreach (IdentifierSamples::temporal() as $sample) {
        $options = [
            'identifier_type' => $sample['class'], 'identifier_now' => new DateTimeImmutable($sample['birth'].' -1 day UTC'),
        ];
        $form = $factory->create(IdentifierType::class, options: $options);
        $form->submit($sample['value']);
        expect($form->isValid())->toBeFalse()
            ->and($form->getTransformationFailure()->getMessage())->toContain('invalid_date');
        $count++;
    }
    expect($count)->toBe(26);
    expect(fn () => $factory->create(IdentifierType::class, options: ['identifier_type' => 'ro.cui']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $factory->create(IdentifierType::class, options: ['identifier_type' => 'ro.vat', 'identifier_options' => ['unknown' => true]]))->toThrow(InvalidArgumentException::class);
});

it('refuses wrong transformer input types and registered objects without unsafe chains', function (): void {
    $transformer = new IdentifierToStringTransformer('cz.rc', now: IdentifierSamples::now());
    $wrongObject = new \Stdnum\SK\Rc('7103194175', IdentifierSamples::now());
    $hostile = new class () implements Stringable {
        public function __toString(): string
        {
            throw new LogicException('Stringable code must not run.');
        }
    };
    foreach ([123, 1.5, false, ['secret' => '7103194175'], $wrongObject, $hostile] as $value) {
        foreach (['transform', 'reverseTransform'] as $method) {
            try {
                $transformer->$method($value);
                test()->fail('Wrong input must fail.');
            } catch (TransformationFailedException $exception) {
                expect($exception->getPrevious())->toBeNull()
                    ->and($exception->getMessage())->not->toContain('7103194175')
                    ->and($exception->getInvalidMessage())->toBeNull();
            }
        }
    }
    $form = identifierFormFactory()->create(IdentifierType::class, options: ['identifier_type' => 'ro.vat']);
    $form->submit(['unexpected' => '11111110']);
    expect($form->isValid())->toBeFalse()->and($form->isSynchronized())->toBeFalse();
});

it('marks every input-bearing Form callback argument for trace protection', function (): void {
    foreach ([
        [IdentifierToStringTransformer::class, 'transform', [0]],
        [IdentifierToStringTransformer::class, 'reverseTransform', [0]],
        [IdentifierType::class, 'buildForm', [0, 1]],
    ] as [$class, $method, $indices]) {
        $parameters = (new ReflectionMethod($class, $method))->getParameters();
        foreach ($indices as $index) {
            expect($parameters[$index]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        }
    }
    $previous = ini_set('zend.exception_ignore_args', '0');
    $max = ini_set('zend.exception_string_param_max_len', '1000000');
    try {
        $input = 'private-identifier-form-value';
        try {
            (new IdentifierToStringTransformer('ro.vat'))->reverseTransform($input);
            test()->fail('Invalid input must fail.');
        } catch (TransformationFailedException $exception) {
            expect((string) $exception)->not->toContain($input);
            $frames = array_values(array_filter($exception->getTrace(), static fn (array $frame): bool => ($frame['function'] ?? '') === 'reverseTransform'));
            expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', (string) $previous);
        ini_set('zend.exception_string_param_max_len', (string) $max);
    }
});

it('registers Form services only when installed and enabled independently of validation', function (): void {
    $enabled = new ContainerBuilder();
    (new StdnumExtension())->load([['validation' => false, 'forms' => true]], $enabled);
    expect($enabled->findTaggedServiceIds('form.type'))->toHaveKey(IdentifierType::class)
        ->and($enabled->findTaggedServiceIds('validator.constraint_validator'))->toBe([]);
    $disabled = new ContainerBuilder();
    (new StdnumExtension())->load([['forms' => false]], $disabled);
    expect($disabled->findTaggedServiceIds('form.type'))->toBe([]);
});

it('roundtrips every supported editable format in the fixture population', function (): void {
    $factory = identifierFormFactory();
    $types = 0;
    $representations = 0;
    foreach (IdentifierSamples::all() as $class => $sample) {
        $native = (new ReflectionMethod($class, 'format'))->getParameters()[0]->getType()->getName();
        $object = (new IdentifierCodec($class, now: IdentifierSamples::now()))->parse($sample['valid']);
        foreach ($native::cases() as $format) {
            if (! in_array($format->name, ['Raw', 'Separated'], true)) {
                expect(fn () => new IdentifierToStringTransformer($class, format: $format))->toThrow(InvalidArgumentException::class);
                continue;
            }
            $form = $factory->create(IdentifierType::class, $object, [
                'identifier_type' => $class, 'identifier_now' => IdentifierSamples::now(), 'identifier_format' => $format,
            ]);
            $view = $form->createView()->vars['value'];
            $form->submit($view);
            expect($form->isValid())->toBeTrue()
                ->and($form->getData()::class)->toBe($class)
                ->and($form->getData()->compact())->toBe($sample['canonical']);
            $representations++;
        }
        $types++;
    }
    expect($types)->toBe(count(IdentifierSamples::all()))->and($representations)->toBeGreaterThanOrEqual($types);
});

it('parses a successful submitted field once without another structural pass while rendering', function (): void {
    $entries = Registry::all();
    $entries[] = [
        'id' => 'xx.form_probe', 'class' => FormParseProbe::class, 'iso' => 'XX',
        'kind' => 'person', 'name' => 'Synthetic Form Probe', 'localName' => null, 'abbreviation' => null,
    ];
    (new ReflectionProperty(Registry::class, 'entries'))->setValue(null, $entries);
    FormParseProbe::$parses = 0;
    try {
        $form = identifierFormFactory()->create(IdentifierType::class, options: ['identifier_type' => 'xx.form_probe']);
        $form->submit('synthetic-form-probe');
        expect($form->isValid())->toBeTrue()
            ->and($form->getData())->toBeInstanceOf(FormParseProbe::class)
            ->and($form->createView()->vars['value'])->toBe('synthetic-form-probe')
            ->and(FormParseProbe::$parses)->toBe(1);
    } finally {
        Registry::flush();
    }
});

final class FormParseProbe implements \Stdnum\Contract\Validator
{
    public static int $parses = 0;

    public static function parse(string $value): self
    {
        self::$parses++;

        return new self();
    }

    public static function check(string $value): ?\Stdnum\Contract\InvalidReason
    {
        return null;
    }

    public function value(): string
    {
        return 'synthetic-form-probe';
    }

    public function compact(): string
    {
        return 'synthetic-form-probe';
    }
}

it('pins native Text Form scalar preprocessing separately from strict transformer callbacks', function (): void {
    $factory = identifierFormFactory();
    $numeric = $factory->create(IdentifierType::class, options: ['identifier_type' => 'ro.vat']);
    $numeric->submit(11111110);
    expect($numeric->isValid())->toBeTrue()
        ->and($numeric->getData()::class)->toBe(\Stdnum\RO\Vat::class)
        ->and($numeric->getData()->compact())->toBe('11111110');
    $optional = $factory->create(IdentifierType::class, options: ['identifier_type' => 'ro.vat', 'required' => false]);
    $optional->submit(false);
    expect($optional->isValid())->toBeTrue()->and($optional->getData())->toBeNull();
    foreach ([11111110, false] as $input) {
        expect(fn () => (new IdentifierToStringTransformer('ro.vat'))->reverseTransform($input))->toThrow(TransformationFailedException::class);
    }
});

it('honors the standard per-field transformation error message', function (): void {
    $form = identifierFormFactory()->create(IdentifierType::class, options: [
        'identifier_type' => 'ro.vat', 'invalid_message' => 'Enter the supplier VAT number.',
    ]);
    $form->submit('?');
    expect($form->isSynchronized())->toBeFalse()
        ->and($form->getErrors()[0]->getMessage())->toBe('Enter the supplier VAT number.');
});
