<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Illuminate\Container\Container;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Str;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use Illuminate\Validation\Validator;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Laravel\Resources\IdentifierResourceConfigurationException;
use Stdnum\Laravel\Resources\IdentifierResourceException;
use Stdnum\Laravel\Rules\IdentifierRule;
use Stdnum\Laravel\StdnumServiceProvider;
use Stdnum\Localization\BundledLocales;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\Semantic\EncodedSex;
use Stdnum\Semantic\PersonalRequirements;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;

function genericLaravel(string $locale = 'en'): Factory
{
    $container = new Container();
    Container::setInstance($container);
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($container);
    $translator = new Translator(new FileLoader(new Filesystem(), __DIR__), $locale);
    $container->instance('translator', $translator);
    $factory = new Factory($translator, $container);
    $container->instance('validator', $factory);
    (new StdnumServiceProvider($container))->boot();

    return $factory;
}

afterEach(function (): void {
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication(null);
    Container::setInstance(null);
});

it('uses the real Laravel rule contract with safe native reasons', function (): void {
    $factory = genericLaravel();
    $rule = IdentifierRule::for('ro.cnp', now: new DateTimeImmutable('2026-06-15 UTC'));
    expect($factory->make(['id' => '1850327414665'], ['id' => $rule])->passes())->toBeTrue()
        ->and($factory->make(['id' => '1850314011233'], ['id' => $rule])->errors()->first('id'))
        ->toBe('The id has an invalid checksum.')
        ->and($rule->failureCode('1850314011233'))->toBe('invalid_checksum')
        ->and($rule->failureCode(1850327414665))->toBe('invalid_type')
        ->and($rule->failureCode(Cnp::parse('1850327414665')))->toBeNull();
});

it('registers the generic extension and message replacer on the actual factory', function (): void {
    $factory = genericLaravel();
    $extensions = (new ReflectionProperty($factory, 'extensions'))->getValue($factory);
    $replacers = (new ReflectionProperty($factory, 'replacers'))->getValue($factory);
    expect($extensions)->toHaveKey('stdnum')
        ->and($replacers)->toHaveKey('stdnum');
});

it('discovers its only provider and registers no rule name beyond stdnum', function (): void {
    $root = dirname(__DIR__, 2);
    $shipped = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/src', FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getFilename(), 'ServiceProvider.php')) {
            $shipped[] = 'Stdnum\\'.strtr(substr($file->getPathname(), strlen($root.'/src/'), -4), '/', '\\');
        }
    }
    $discovered = json_decode((string) file_get_contents($root.'/composer.json'), true, flags: JSON_THROW_ON_ERROR)['extra']['laravel']['providers'];
    $factory = new Factory(new Translator(new FileLoader(new Filesystem(), __DIR__), 'en'));
    $container = new Container();
    $container->instance('validator', $factory);
    foreach ($discovered as $provider) {
        (new $provider($container))->boot();
    }

    $validator = $factory->make([], []);
    expect($discovered)->toBe([StdnumServiceProvider::class])
        ->and($shipped)->toBe($discovered)
        ->and([array_keys($validator->extensions), array_keys($validator->replacers)])->toBe([['stdnum'], ['stdnum']]);
});

it('waits for the validator and registers its rule on every new instance', function (): void {
    $container = new Container();
    // Casts and resources need no validator, so an application can omit Laravel's provider.
    (new StdnumServiceProvider($container))->boot();
    $container->singleton('validator', static fn (): Factory => new Factory(new Translator(new FileLoader(new Filesystem(), __DIR__), 'en')));
    $errors = static fn (): array => $container->make('validator')->make(['id' => '?'], ['id' => 'stdnum:ro.cnp'])->errors()->all();

    expect($errors())->toBe(['The id has an invalid format.']);
    $container->forgetInstance('validator');
    expect($errors())->toBe(['The id has an invalid format.']);
});

it('leaves the rule name cnp to the application, whichever provider boots first', function (bool $packageFirst): void {
    $container = new Container();
    $package = static fn () => (new StdnumServiceProvider($container))->boot();
    $aged = static fn (string $years): IdentifierRule => IdentifierRule::for('ro.cnp', requirements: new PersonalRequirements(minAge: (int) $years, allowInferredBirthDate: true));
    $application = static fn () => $container->afterResolving('validator', static function (Factory $factory) use ($aged): void {
        $factory->extend('cnp', static fn (string $attribute, mixed $value, array $parameters): bool => $aged($parameters[0])->failureCode($value) === null, 'The :attribute must belong to a person aged :years or over.');
        $factory->replacer('cnp', static fn (string $message, string $attribute, string $rule, array $parameters): string => str_replace(':years', $parameters[0], $message));
    });
    foreach ($packageFirst ? [$package, $application] : [$application, $package] as $boot) {
        $boot();
    }
    $container->singleton('validator', static fn (): Factory => new Factory(new Translator(new FileLoader(new Filesystem(), __DIR__), 'en')));
    $errors = static fn (string $value, array $messages = []): array => $container->make('validator')
        ->make(['id' => $value], ['id' => ['stdnum:ro.cnp', 'cnp:18']], $messages)->errors()->all();

    expect($errors('1850314011238'))->toBe([])
        ->and($errors(Cnp::fake(minAge: 5, maxAge: 5, seed: 3)->value))->toBe(['The id must belong to a person aged 18 or over.'])
        ->and($errors('?', ['id.cnp' => 'Ask for :years in :attribute.']))->toBe(['The id has an invalid format.', 'Ask for 18 in id.']);
})->with(['package first' => true, 'application first' => false]);

it('describes a failure the package callback did not produce', function (): void {
    $factory = genericLaravel();
    $factory->extend('stdnum', static fn (): bool => false);

    expect($factory->make(['id' => '?'], ['id' => 'stdnum:mine'])->errors()->first())->toBe('The id could not be validated.')
        ->and($factory->make(['id' => '?'], ['id' => 'stdnum'])->errors()->first())->toBe('The id could not be validated.');
});

it('protects wildcard request keys in retained outcomes', function (): void {
    $factory = genericLaravel();
    $privateKey = 'synthetic-private-request-key';
    $validator = $factory->make(['ids' => [$privateKey => 'bad']], ['ids.*' => 'stdnum:ro.vat']);
    expect($validator->fails())->toBeTrue();
    $extension = (new ReflectionProperty($factory, 'extensions'))->getValue($factory)['stdnum'];
    $bridge = (new ReflectionFunction($extension))->getClosureThis();
    $outcomes = (new ReflectionProperty($bridge, 'outcomes'))->getValue($bridge);
    expect(json_encode($outcomes[$validator], JSON_THROW_ON_ERROR))->not->toContain($privateKey);
});

it('protects wildcard request keys in callback traces', function (): void {
    $factory = genericLaravel();
    $privateKey = 'synthetic-private-request-key';
    $previous = ini_set('zend.exception_ignore_args', '0');
    $seen = 0;
    try {
        $factory->make(['ids' => [$privateKey => 'bad']], ['ids.*' => 'stdnum:ro.unknown'])->passes();
        $this->fail('Unknown selector must remain a configuration failure.');
    } catch (InvalidArgumentException $exception) {
        foreach ($exception->getTrace() as $frame) {
            if (($frame['class'] ?? null) === \Stdnum\Laravel\Validation\DeclarativeRule::class && $frame['function'] === 'validate') {
                $seen++;
                expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
        expect($seen)->toBe(1);
    } finally {
        ini_set('zend.exception_ignore_args', $previous);
    }
});

it('forwards the clock and revalidates temporal objects under the selected policy', function (array $row): void {
    $before = (new DateTimeImmutable($row['birth'].' UTC'))->modify('-1 day');
    $codec = new IdentifierCodec($row['class'], now: IdentifierSamples::now());
    $object = $codec->parse($row['value']);
    $rule = IdentifierRule::for($row['class'], now: $before);
    expect($rule->failureCode($row['value']))->not->toBeNull()
        ->and($rule->failureCode($object))->not->toBeNull()
        ->and(IdentifierRule::for($row['class'], now: IdentifierSamples::now())->failureCode($row['value']))->toBeNull();
})->with(fn (): array => array_map(static fn (array $row): array => [$row], IdentifierSamples::temporal()));

it('gives a CNP and its parsed object the same verdict on the day of the validation', function (): void {
    $value = '7270418122008'; // Born on 18 April 1927, or 2027 once that day has come.
    [$before, $after] = [new DateTimeImmutable('2026-06-15 UTC'), new DateTimeImmutable('2027-06-15 UTC')];
    foreach ([[$before, null], [$after, 'requirement_unavailable']] as [$now, $expected]) {
        $rule = IdentifierRule::for('ro.cnp', now: $now, requirements: new PersonalRequirements(minAge: 18));
        foreach ([$value, Cnp::parse($value, $before), Cnp::parse($value, $after)] as $input) {
            expect($rule->failureCode($input))->toBe($expected);
        }
        expect($rule->failureCode(new Pesel('55030148659')))->toBe('wrong_identifier_type');
    }
});

it('compares requirements without a day on the day of the rule, or else on the current one', function (string $type, string $value, string $birth): void {
    $code = static fn (int $minAge, ?DateTimeImmutable $now = null, array $options = []): ?string => IdentifierRule::for($type, $options, $now, new PersonalRequirements(minAge: $minAge))->failureCode($value);
    // The rule's own calendar day counts, even when UTC has another one.
    $eve = new DateTimeImmutable($birth.' 23:30 America/New_York +18 years -1 day');
    $birthday = new DateTimeImmutable($birth.' 00:30 Europe/Bucharest +18 years');
    // A year of margin on both sides keeps the current day out of the expected results.
    $years = (int) gmdate('Y') - (int) substr($birth, 0, 4);

    expect($code(18, $eve))->toBe('requirement_mismatch')
        ->and($code(18, options: ['now' => $eve]))->toBe('requirement_mismatch')
        ->and($code(18, $birthday))->toBeNull()
        ->and($code($years - 1))->toBeNull()
        ->and($code($years + 1))->toBe('requirement_mismatch');
})->with([
    ['ro.cnp', '1850314011238', '1985-03-14'],
    ['pl.pesel', '55030148659', '1955-03-01'],
]);

it('accepts only the sex that a CNP encodes', function (string $value, EncodedSex $encoded): void {
    foreach (EncodedSex::cases() as $sex) {
        $rule = IdentifierRule::for('ro.cnp', requirements: new PersonalRequirements(sex: $sex));
        expect($rule->failureCode($value))->toBe($sex === $encoded ? null : 'requirement_mismatch');
    }
})->with([
    'male' => ['1850314011238', EncodedSex::Male],
    'female' => ['2901105224561', EncodedSex::Female],
]);

it('reads an ambiguous century of a CNP only when the rule allows it', function (): void {
    $factory = genericLaravel();
    $now = new DateTimeImmutable('2026-06-14 UTC');
    $value = '7080615471238'; // Born on 15 June 1908 or 2008.
    $unavailable = 'id — The identifier does not provide enough information to determine whether the requirement is met.';
    foreach ([
        [new PersonalRequirements(minAge: 18), 'requirement_unavailable', $unavailable],
        [new PersonalRequirements(maxAge: 17), 'requirement_unavailable', $unavailable],
        [new PersonalRequirements(minAge: 18, allowInferredBirthDate: true), 'requirement_mismatch', 'id — The identifier does not meet the requirement.'],
        [new PersonalRequirements(maxAge: 17, allowInferredBirthDate: true), null, ''],
    ] as [$requirements, $code, $message]) {
        $rule = IdentifierRule::for('ro.cnp', now: $now, requirements: $requirements);
        expect($rule->failureCode($value))->toBe($code)
            ->and($factory->make(['id' => $value], ['id' => $rule])->errors()->first())->toBe($message);
    }
});

it('accepts the native exceptional formats and options without country adapter maps', function (array $row): void {
    expect(IdentifierRule::for($row['class'], options: $row['options'], now: IdentifierSamples::now())->failureCode($row['value']))->toBeNull();
})->with(fn (): array => array_map(static fn (array $row): array => [$row], IdentifierSamples::exceptional()));

it('preserves application catalogue precedence and deterministic language fallbacks', function (): void {
    $factory = genericLaravel('ro');
    $translator = Container::getInstance()->make('translator');
    $translator->addLines(['validation.stdnum' => 'Application :attribute.'], 'ro');
    expect($factory->make(['id' => 'bad'], ['id' => 'stdnum:ro.vat'])->errors()->first('id'))->toBe('Application id.');
    $translator->addLines(['validation.custom.id.stdnum' => 'Field :attribute.'], 'ro');
    expect($factory->make(['id' => 'bad'], ['id' => 'stdnum:ro.vat'])->errors()->first('id'))->toBe('Field id.');
    $translator->addLines(['validation.types.ro.cnp.invalid_checksum' => 'Type override :attribute.'], 'ro', 'stdnum');
    expect($factory->make(['id' => '1850314011233'], ['id' => IdentifierRule::for('ro.cnp')])->errors()->first('id'))->toBe('Type override id.');
    $fallback = genericLaravel('unavailable_locale');
    expect($fallback->make(['id' => '1850314011233'], ['id' => 'stdnum:ro.cnp'])->errors()->first('id'))->toBe('The id has an invalid checksum.');
});

it('keeps application lookups of retired CNP keys separate from validation', function (): void {
    $factory = genericLaravel('ro_RO');
    $translator = $factory->getTranslator();
    $translator->setFallback('en');
    $key = 'stdnum::validation.cnp_summary';
    expect($translator->get($key))->toBe($key);

    $translator->addLines([
        'validation.cnp_summary' => 'Legacy summary.',
        'validation.cnp_invalid' => 'Legacy failure.',
        'validation.cnp_min_age' => 'Legacy age.',
        'validation.cnp_female' => 'Legacy sex.',
    ], 'en', 'stdnum');
    expect($translator->get($key))->toBe('Legacy summary.');

    $error = static fn (string $input, string|IdentifierRule $rule): string => $factory
        ->make(['id' => $input], ['id' => $rule])->errors()->first('id');
    $day = new DateTimeImmutable('2026-06-15 UTC');
    $age = IdentifierRule::for('ro.cnp', now: $day, requirements: new PersonalRequirements(minAge: 18));
    $sex = IdentifierRule::for('ro.cnp', now: $day, requirements: new PersonalRequirements(sex: EncodedSex::Female));
    $mismatch = 'id — The identifier does not meet the requirement.';
    expect($error('synthetic-canary', 'stdnum:ro.cnp'))->toBe('The id has an invalid format.')
        ->and($error('1850314011233', $age))->toBe('The id has an invalid checksum.')
        ->and($error('6101231155558', $age))->toBe($mismatch)
        ->and($error('1850314011238', $sex))->toBe($mismatch);

    $translator->addLines(['validation.types.ro.cnp.requirement_mismatch' => 'Review :attribute.'], 'ro_RO', 'stdnum');
    expect($error('6101231155558', $age))->toBe('Review id.')
        ->and($error('1850314011238', $sex))->toBe('Review id.');
});

it('preserves declarative presence behavior and custom message precedence', function (): void {
    $factory = genericLaravel();
    foreach ([[], ['id' => null], ['id' => '']] as $data) {
        expect($factory->make($data, ['id' => 'nullable|stdnum:ro.vat'])->passes())->toBeTrue()
            ->and($factory->make($data, ['id' => 'required|stdnum:ro.vat'])->passes())->toBeFalse();
    }
    expect($factory->make([], ['id' => 'sometimes|stdnum:ro.vat'])->passes())->toBeTrue()
        ->and($factory->make(['id' => []], ['id' => 'stdnum:ro.vat'])->passes())->toBeFalse()
        ->and($factory->make(['id' => 'bad'], ['id' => 'stdnum:ro.vat'], ['id.stdnum' => 'Custom :attribute.'])->errors()->first('id'))->toBe('Custom id.');
});

it('keeps reasons separate across fields, repeated validation and validators', function (): void {
    $factory = genericLaravel('ro');
    $a = $factory->make(['a' => '1850314011233', 'b' => []], ['a' => 'stdnum:ro.cnp', 'b' => 'stdnum:ro.cnp']);
    expect($a->errors()->first('a'))->toBe('Suma de control pentru câmpul a este incorectă.')
        ->and($a->errors()->first('b'))->toBe('Valoarea din câmpul b are un tip incorect.');
    $a->setData(['a' => [], 'b' => '1850314011233']);
    expect($a->fails())->toBeTrue();
    expect($a->errors()->first('a'))->toContain('tip incorect')
        ->and($a->errors()->first('b'))->toContain('Suma de control')
        ->and($factory->make(['a' => '1850327414665'], ['a' => 'stdnum:ro.cnp'])->passes())->toBeTrue();
});

it('rejects declarative option languages and unsafe configuration', function (string|array $rule): void {
    genericLaravel()->make(['id' => '1850314011238'], ['id' => [$rule]])->passes();
})->with([
    'stdnum', 'stdnum:ro.cnp,now', 'stdnum:ro.cnp,adult', 'stdnum:DateTime', 'stdnum:ro.cui', 'stdnum:cnp', 'stdnum:cnp:adult',
    'an enum case' => [['stdnum', Gender::Female]],
])->throws(InvalidArgumentException::class);

it('has no rule named cnp for an application that defines none', function (string $rule): void {
    genericLaravel()->make(['id' => '1850314011238'], ['id' => $rule])->passes();
})->with(['cnp', 'cnp:adult'])->throws(BadMethodCallException::class, 'validateCnp');

it('validates every registered type through both real Laravel pathways', function (string $class, array $sample): void {
    $factory = genericLaravel();
    $id = Registry::idFor($class);
    $object = (new IdentifierCodec($id, now: IdentifierSamples::now()))->parse($sample['valid']);
    foreach ([IdentifierRule::for($id, now: IdentifierSamples::now()), 'stdnum:'.$id] as $rule) {
        foreach ([$sample['valid'], $sample['normalized'], $object] as $value) {
            expect($factory->make(['id' => $value], ['id' => [$rule]])->passes())->toBeTrue();
        }
        foreach ([$sample['invalid'], 1, false, ['value' => $sample['valid']], new stdClass(), new class () implements Stringable {
            public function __toString(): string
            {
                return '1850327414665';
            }
        }] as $value) {
            expect($factory->make(['id' => $value], ['id' => [$rule]])->fails())->toBeTrue();
        }
    }
})->with(fn (): array => array_map(static fn (string $class, array $sample): array => [$class, $sample], array_keys(IdentifierSamples::all()), array_values(IdentifierSamples::all())));

it('keeps the specific reason for request keys containing dots or asterisks', function (): void {
    $factory = genericLaravel();
    $invalid = 'DE44000000010000000002';
    foreach (['k1', 'a.b', 'a*b', 'a.b*c'] as $key) {
        $data = ['items' => [$key => ['iban' => $invalid], 'valid' => ['iban' => 'DE83314159260002718281']]];
        $declarative = $factory->make($data, ['items.*.iban' => 'stdnum:global.iban']);
        $object = $factory->make($data, ['items.*.iban' => [IdentifierRule::for('global.iban')]]);
        expect($declarative->errors()->all())->toBe(["The items.$key.iban has an invalid checksum."])
            ->and($object->errors()->all())->toBe($declarative->errors()->all());
    }
    expect($factory->make(['items' => ['a.b' => ['iban' => 'DE89']]], ['items.*.iban' => 'stdnum:global.iban'])->errors()->first())
        ->toBe('The items.a.b.iban has an invalid length.');
});

it('formats translated reason text with Laravel wildcard positions and attribute case', function (): void {
    $factory = genericLaravel('ro');
    $factory->getTranslator()->addLines([
        'validation.types.ro.vat.invalid_format' => ':Attribute # :position (:index)',
    ], 'ro', 'stdnum');
    $data = ['items' => [['id' => '?'], ['id' => '?']]];
    $rule = ['items.*.id' => 'stdnum:ro.vat'];
    $labels = ['items.*.id' => 'field :position'];
    expect($factory->make($data, $rule, [], $labels)->errors()->first('items.1.id'))
        ->toBe('Field 2 # 2 (1)')
        ->and($factory->make($data, $rule, ['items.*.id.stdnum' => 'Custom :position'], $labels)->errors()->first('items.1.id'))
        ->toBe('Custom 2');
});

it('prevents wildcard keys injecting :input into package messages and preserves trusted labels', function (string $key, string $rule, string $locale): void {
    $factory = genericLaravel($locale);
    $data = ['rows' => [$key => 'synthetic-canary']];
    $rules = ['rows.*' => [$rule === IdentifierRule::class ? IdentifierRule::for('ro.cnp') : $rule]];
    $errors = $factory->make($data, $rules)->errors();
    expect($errors->keys())->toBe(['rows.'.$key])
        ->and($errors->first())->not->toContain('synthetic-canary')
        ->and($errors->first())->toContain($locale === 'ro' ? 'identificator' : 'identifier');
    $trusted = $factory->make($data, $rules, [], ['rows.'.$key => 'account']);
    expect($trusted->errors()->first())->toContain('account');
})->with([':input', ':Input', ':INPUT', 'a:input', 'a.:input*b', ':ATTRIBUTEinput:', ':Attributeinput:', ':Attributenput:i'])->with([
    IdentifierRule::class,
    'stdnum:ro.cnp',
])->with(['en', 'ro']);

function historicalLaravel(string $locale): Factory
{
    $factory = genericLaravel($locale);
    // Model only the historical passes involved. Use real wildcard expansion,
    // display names, value lookup, validation, message selection and replacers.
    $factory->resolver(static fn (...$args) => new class (...$args) extends Validator {
        public function makeReplacements($message, $attribute, $rule, $parameters): string
        {
            $label = $this->getDisplayableAttribute($attribute);
            $message = str_replace(':attribute', $label, $message);
            $message = str_replace(':ATTRIBUTE', Str::upper($label), $message);
            $message = str_replace(':Attribute', Str::ucfirst($label), $message);
            $message = $this->replaceInputPlaceholder($message, $attribute);
            $name = Str::snake($rule);

            return isset($this->replacers[$name])
                ? $this->callReplacer($message, $attribute, $name, $parameters, $this)
                : $message;
        }
    });

    return $factory;
}

it('renders each bundled catalogue through Laravel', function (string $locale): void {
    $factory = genericLaravel($locale);
    $translator = $factory->getTranslator();
    $catalogue = require BundledLocales::FILES[$locale];
    foreach ($catalogue as $key => $text) {
        expect($translator->get('stdnum::validation.'.$key))->toBe($text);
    }

    expect($factory->make(['id' => 'synthetic-canary'], ['id' => 'stdnum:ro.cnp'])->errors()->first())
        ->toBe(str_replace(':attribute', 'id', $catalogue['invalid_format']))
        ->and((new IdentifierResourceException('invalid_type', 'ro.cnp'))->getMessage())
        ->toBe(str_replace(':attribute', $catalogue['resource_label'], $catalogue['invalid_type']));
})->with(fn (): array => array_keys(BundledLocales::FILES));

it('protects defaults under successive Laravel attribute and input passes', function (string $key, string $locale): void {
    $factory = historicalLaravel($locale);
    $catalogue = require BundledLocales::FILES[$locale];
    $attribute = 'rows.'.$key;
    $labels = ['rows.*' => 'account:code'];
    $data = ['rows' => [$key => 'synthetic-canary']];
    if (str_starts_with($key, 'a.')) {
        // A decoded literal dot causes Laravel to normalize the name and look up a nested value.
        $data['rows']['a'] = [substr($key, 2) => 'synthetic-canary'];
        $labels = [$attribute => 'account:code'];
    }
    foreach ([IdentifierRule::for('ro.cnp'), 'stdnum:ro.cnp'] as $rule) {
        $rules = ['rows.*' => [$rule]];
        $validator = $factory->make($data, $rules);
        // Positive control: an unprotected template discloses the synthetic value.
        expect($validator->makeReplacements(':attribute', $attribute, '', []))->toContain('synthetic-canary');
        $message = $validator->errors()->first($attribute);
        expect($message)->not->toContain('synthetic-canary')
            ->and($message)->toContain($catalogue['resource_label']);
        $trusted = $factory->make($data, $rules, [], $labels);
        expect($trusted->errors()->first($attribute))->toContain('account:code');
    }
})->with([':input', ':ATTRIBUTEinput:', ':Attributeinput:', ':Attributenput:i', "a.:in\u{2009}put"])->with(fn (): array => array_keys(BundledLocales::FILES));

it('keeps ordinary field names separate from every bundled Laravel template under historical interpolation', function (string $locale): void {
    $factory = historicalLaravel($locale);
    $catalogue = require BundledLocales::FILES[$locale];
    foreach (['input', 'nput', 'put', 'ut', 't'] as $attribute) {
        $validator = $factory->make([$attribute => 'synthetic-canary'], []);
        foreach ($catalogue as $template) {
            if (str_contains($template, ':attribute')) {
                expect($validator->makeReplacements($template, $attribute, '', []))
                    ->toBe(str_replace(':attribute', $attribute, $template));
            }
        }
    }
})->with(fn (): array => array_keys(BundledLocales::FILES));

it('exposes unsafe template joins in the historical model with ordinary field names', function (string $template, string $attribute, string $expected): void {
    $factory = historicalLaravel('en');
    // Controlled overrides bypass the generator to prove the risk it must exclude.
    $factory->getTranslator()->addLines(['validation.invalid_format' => $template], 'en', 'stdnum');
    expect($factory->make([$attribute => 'synthetic-canary'], [$attribute => 'stdnum:ro.cnp'])->errors()->first())->toBe($expected);
})->with([
    ['x::attribute', 'input', 'xsynthetic-canary'],
    ['x:i:attribute', 'nput', 'xsynthetic-canary'],
    ['x:inp:attribute', 'ut', 'xsynthetic-canary'],
    ['x: :attribute', 'input', 'x: input'],
]);

it('uses one translation context for object templates and their protected labels', function (): void {
    $factory = genericLaravel('ro');
    $data = ['rows' => [':input' => '?']];
    $message = static fn ($rule, array $labels = []) => $factory->make($data, ['rows.*' => [$rule]], [], $labels)->errors()->first();
    Container::setInstance(null);
    $object = IdentifierRule::for('ro.cnp');
    expect($message($object))->toBe('The identifier has an invalid format.')
        ->and($message($object, ['rows.*' => 'account']))->toBe('The account has an invalid format.');

    $containerTranslator = genericLaravel()->getTranslator();
    $containerTranslator->addLines(['validation.resource_label' => 'account number'], 'en', 'stdnum');
    expect($message($object))->toBe('The account number has an invalid format.')
        ->and($message('stdnum:ro.cnp'))->toBe('Câmpul identificator are un format incorect.');

    $containerTranslator->setLocale('ro');
    $factory->getTranslator()->setLocale('en');
    expect($message($object))->toBe('Câmpul identificator are un format incorect.');
    $containerTranslator->addLines(['validation.invalid_format' => 'Verificați :attribute.'], 'ro', 'stdnum');
    expect($message($object))->toBe('Verificați identificator.')
        ->and($factory->getTranslator()->getLocale())->toBe('en')
        ->and($containerTranslator->getLocale())->toBe('ro');
});

it('requests a Resource label only for messages that use it', function (): void {
    $translator = genericLaravel('xx')->getTranslator();
    $translator->addLines([
        'validation.types.ro.cnp.invalid_context' => 'Check the configuration.',
        'validation.types.ro.cnp.invalid_type' => 'Check :attribute.',
    ], 'xx', 'stdnum');
    $missing = [];
    $translator->handleMissingKeysUsing(static function (string $key) use (&$missing): string {
        $missing[] = $key;

        return $key;
    });

    expect((new IdentifierResourceConfigurationException('invalid_context', 'ro.cnp'))->getMessage())
        ->toBe('Check the configuration.')
        ->and($missing)->toBe([])
        ->and((new IdentifierResourceException('invalid_type', 'ro.cnp'))->getMessage())->toBe('Check identifier.')
        ->and($missing)->toBe(['stdnum::validation.resource_label']);
});

it('substitutes Resource attribute cases once using the translated label', function (): void {
    $translator = genericLaravel('ro')->getTranslator();
    $translator->addLines([
        'validation.invalid_type' => ':Attribute / :attribute / :ATTRIBUTE',
        'validation.invalid_context' => ':ATTRIBUTE',
        'validation.resource_label' => 'înregistrare :attribute :ATTRIBUTE',
    ], 'ro', 'stdnum');
    expect((new IdentifierResourceException('invalid_type', 'ro.cnp'))->getMessage())
        ->toBe('Înregistrare :attribute :ATTRIBUTE / înregistrare :attribute :ATTRIBUTE / ÎNREGISTRARE :ATTRIBUTE :ATTRIBUTE')
        ->and((new IdentifierResourceConfigurationException('invalid_context', 'ro.cnp'))->getMessage())
        ->toBe('ÎNREGISTRARE :ATTRIBUTE :ATTRIBUTE');
});

it('uses the localized wildcard label in every attribute case and leaves ordinary field labels alone', function (): void {
    $factory = genericLaravel('ro');
    $factory->getTranslator()->addLines([
        'validation.types.ro.cnp.invalid_format' => ':Attribute / :ATTRIBUTE / :attribute',
        'validation.resource_label' => 'cod',
    ], 'ro', 'stdnum');
    foreach ([IdentifierRule::for('ro.cnp'), 'stdnum:ro.cnp'] as $rule) {
        $message = $factory->make(['rows' => [':input' => 'synthetic-canary']], ['rows.*' => [$rule]])->errors()->first();
        expect($message)->toBe('Cod / COD / cod');
        $custom = $factory->make(['id' => 'synthetic-canary'], ['id' => [$rule]], [], ['id' => ':input']);
        // Host patch versions differ on nested placeholders in trusted display names.
        $native = $custom->makeReplacements(':Attribute / :ATTRIBUTE / :attribute', 'id', '', []);
        expect($custom->errors()->first())->toBe($native);
    }
});

it('leaves explicit application input placeholders with Laravel', function (): void {
    $factory = genericLaravel();
    foreach ([IdentifierRule::for('ro.cnp'), 'stdnum:ro.cnp'] as $rule) {
        $custom = 'id.'.(is_string($rule) ? explode(':', $rule)[0] : $rule::class);
        $validator = $factory->make(['id' => 'synthetic-canary'], ['id' => [$rule]], [$custom => 'App :attribute / :input']);
        expect($validator->errors()->first())->toBe('App id / synthetic-canary');
    }
});

it('localizes Resource labels on both data and configuration errors without masking invalid_type overrides', function (): void {
    $factory = genericLaravel('ro');
    expect((new IdentifierResourceException('invalid_type', 'ro.cnp'))->getMessage())->toBe('Valoarea din câmpul identificator are un tip incorect.');
    $translator = $factory->getTranslator();
    $translator->addLines(['validation.invalid_type' => 'Tip :attribute.', 'validation.invalid_context' => 'Context :attribute.'], 'ro', 'stdnum');
    expect((new IdentifierResourceException('invalid_type', 'ro.cnp'))->getMessage())->toBe('Tip identificator.')
        ->and((new IdentifierResourceConfigurationException('invalid_context', 'ro.cnp'))->getMessage())->toBe('Context identificator.');
    $translator->addLines(['validation.resource_label' => 'cod'], 'ro', 'stdnum');
    expect((new IdentifierResourceException('invalid_type', 'ro.cnp'))->getMessage())->toBe('Tip cod.')
        ->and((new IdentifierResourceException('invalid_type'))->getMessage())->toBe('Câmpul cod trebuie să fie un obiect identificator de un tip înregistrat.');
    $translator->addLines([
        'validation.types.ro.cnp.invalid_type' => 'Tip CNP.',
        'validation.types.ro.cnp.invalid_context' => 'Context CNP.',
    ], 'ro', 'stdnum');
    expect((new IdentifierResourceException('invalid_type', 'ro.cnp'))->getMessage())->toBe('Tip CNP.')
        ->and((new IdentifierResourceConfigurationException('invalid_context', 'ro.cnp'))->getMessage())->toBe('Context CNP.')
        ->and((new IdentifierResourceConfigurationException('invalid_context'))->getMessage())->toBe('Context cod.');
    $translator->setLocale('unexpected');
    $translator->setFallback('en');
    expect((new IdentifierResourceException('invalid_type', 'ro.cnp'))->getMessage())->toBe('The identifier has an incorrect input type.');
});

it('protects a decoded wildcard label when Laravel removes whitespace from its token', function (): void {
    $factory = genericLaravel();
    $token = ":in\u{2009}put";
    $data = ['rows' => ["a.$token" => 'bad', 'a' => [$token => 'nested-canary']]];
    foreach ([IdentifierRule::for('ro.cnp'), 'stdnum:ro.cnp'] as $rule) {
        $error = $factory->make($data, ['rows.*' => [$rule]])->errors()->first("rows.a.$token");
        expect($error)->not->toContain('nested-canary')
            ->and($error)->toContain('identifier');
    }
});

it('separates native reasons from optional personal requirements on the Laravel field', function (): void {
    $factory = genericLaravel('ro');
    $at = new DateTimeImmutable('2023-02-28 23:59 -10:00');
    $requirements = new PersonalRequirements($at, minAge: 23);
    $rule = IdentifierRule::for('pl.pesel', requirements: $requirements);
    $raw = '00222901536';
    $artificial = IdentifierRule::for('fi.hetu', ['allowArtificial' => true], requirements: $requirements);
    expect($rule->failureCode('00222901537'))->toBe('invalid_checksum')
        ->and($rule->failureCode('10410212711'))->toBe('invalid_date')
        ->and($rule->failureCode('55030148659'))->toBeNull()
        ->and($rule->failureCode(new Stdnum\PL\Pesel\Pesel($raw)))->toBe('requirement_mismatch')
        ->and($artificial->failureCode('131052-900W'))->toBe('requirement_unavailable')
        ->and($factory->make(['id' => null], ['id' => ['nullable', $rule]])->passes())->toBeTrue()
        ->and($factory->make(['id' => $raw], ['id' => $rule])->errors()->first('id'))
        ->toBe('id — Identificatorul nu îndeplinește cerința.')
        ->and(fn () => IdentifierRule::for('pl.pesel', options: ['now' => $at], now: $at, requirements: $requirements))->toThrow(InvalidArgumentException::class);
    $factory->getTranslator()->addLines(['validation.types.pl.pesel.requirement_mismatch' => 'Review :attribute.'], 'ro', 'stdnum');
    expect($factory->make(['id' => $raw], ['id' => $rule])->errors()->first('id'))->toBe('Review id.');
});

it('translates personal requirements through the Laravel catalogue', function (string $locale): void {
    $factory = genericLaravel($locale);
    $catalogue = require BundledLocales::FILES[$locale];
    $requirements = new PersonalRequirements(new DateTimeImmutable('2023-02-28'), minAge: 23);
    $rule = IdentifierRule::for('pl.pesel', requirements: $requirements);
    $optional = IdentifierRule::for('fi.hetu', ['allowArtificial' => true], requirements: $requirements);
    $rtl = in_array($locale, ['ar', 'dv', 'fa', 'he', 'ps', 'ur'], true);
    $format = static fn (string $field, string $text): string => $rtl ? "$text ($field)" : "$field — $text";
    foreach ([[$rule, '00222901536', 'plain_requirement_mismatch'], [$optional, '131052-900W', 'plain_requirement_unavailable']] as [$check, $value, $key]) {
        $data = ['rows' => [':input' => $value]];
        $rules = ['rows.*' => [$check]];
        expect($factory->make($data, $rules)->errors()->first('rows.:input'))->toBe($format($catalogue['resource_label'], $catalogue[$key]))
            ->and($factory->make($data, $rules, [], ['rows.*' => 'Field A'])->errors()->first('rows.:input'))->toBe($format('Field A', $catalogue[$key]));
    }
})->with(fn (): array => array_keys(BundledLocales::FILES));

it('separates Laravel field labels from the plain contextual messages', function (): void {
    foreach (BundledLocales::FILES as $locale => $file) {
        $messages = require $file;
        foreach (['requirement_mismatch', 'requirement_unavailable'] as $key) {
            expect(substr_count($messages[$key], ':attribute'))->toBe(1, $locale)
                ->and($messages[$key])->toContain($messages['plain_'.$key]);
        }
    }
});

it('distinguishes a skipped legacy rule from an unknown rule and an application extension', function (): void {
    $factory = genericLaravel();
    $rules = ['required| cnp', 'required| cnp:adult', ['required', ' cnp :adult'], ['required', 'cnp ']];
    expect($factory->make([], ['id' => 'cnp'])->passes())->toBeTrue()
        ->and($factory->make(['id' => ' '], ['id' => 'cnp:adult'])->passes())->toBeTrue();

    foreach ($rules as $rule) {
        expect(fn () => $factory->make(['id' => 'malformed'], ['id' => $rule])->passes())->toThrow(BadMethodCallException::class);
    }

    $factory->extend('cnp', static fn (): bool => true);
    foreach ($rules as $rule) {
        expect($factory->make(['id' => 'malformed'], ['id' => $rule])->passes())->toBeTrue();
    }
    expect($factory->make(['id' => 'malformed'], ['id' => 'stdnum:ro.cnp'])->fails())->toBeTrue();
});

it('applies the local day to both CNP readings and the age check', function (): void {
    $policy = new PersonalRequirements(minAge: 18);
    // Same instants on different calendar days. Synthetic values cover both residents in summer and winter.
    foreach (['2026-04-22' => ['7260422036420', '8260422036422'], '2026-12-27' => ['7261227036428', '8261227036421']] as $date => $values) {
        $local = new DateTimeImmutable($date.' 00:01 Europe/Bucharest');
        $utc = $local->setTimezone(new DateTimeZone('UTC'));
        $shared = IdentifierRule::for('ro.cnp', now: $local, requirements: $policy);
        $separate = IdentifierRule::for('ro.cnp', now: $utc, requirements: new PersonalRequirements(at: $local, minAge: 18));
        foreach ($values as $value) {
            // The newer reading only becomes possible at local midnight.
            expect($shared->failureCode($value))->toBe('requirement_unavailable')
                ->and($shared->failureCode(Cnp::parse($value, $utc)))->toBe('requirement_unavailable')
                ->and($separate->failureCode($value))->toBeNull();
        }
    }
});

it('uses one inline message key for age and sex checks on the same field', function (): void {
    $factory = genericLaravel();
    $day = new DateTimeImmutable('2026-06-15 UTC');
    $rules = ['bail', 'required', 'stdnum:ro.cnp',
        IdentifierRule::for('ro.cnp', now: $day, requirements: new PersonalRequirements(minAge: 18)),
        IdentifierRule::for('ro.cnp', now: $day, requirements: new PersonalRequirements(sex: EncodedSex::Female)),
    ];
    $messages = ['id.stdnum' => 'Enter a valid CNP.', 'id.'.IdentifierRule::class => 'Check the age and sex.'];
    $error = static fn (string $value): string => $factory->make(['id' => $value], ['id' => $rules], $messages)->errors()->first('id');

    expect($error('malformed'))->toBe('Enter a valid CNP.')
        ->and($error('6101231155558'))->toBe('Check the age and sex.')
        ->and($error('1850314011238'))->toBe('Check the age and sex.')
        ->and($error('2901105224561'))->toBe('');
});
