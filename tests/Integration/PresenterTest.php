<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Validator;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\PresentationException;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Enum\CnpFormat;
use Stdnum\Support\Mask;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;

function presentationSamples(): array
{
    $rows = [];
    $labels = IdentifierSamples::selectorLabels();
    foreach (IdentifierSamples::all() as $class => $sample) {
        $rows[$labels[$class]] = [$class, $sample];
    }

    return $rows;
}

it('requires exact registry and presenter specimen populations', function (): void {
    $classes = array_column(Registry::all(), 'class');
    $fixtures = array_keys(IdentifierSamples::all());
    sort($classes);
    sort($fixtures);
    expect($classes)->toBe($fixtures)
        ->and(presentationSamples())->toHaveCount(count($fixtures));
});

it('uses canonical defaults across presenter entry points', function (): void {
    $presenter = new IdentifierPresenter();
    $number = \Stdnum\RO\Vat::parse('11111110');
    expect($presenter->present($number))->toBe('11111110')
        ->and($presenter->nullable($number))->toBe('11111110')
        ->and($presenter->fromString('ro.vat', 'RO 111 111 10'))->toBe('11111110')
        ->and($presenter->present($number, 'masked'))->toBe('******10');
});

it('presents each registered type canonically and masks through its native contract', function (string $class, array $sample): void {
    $presenter = new IdentifierPresenter();
    $identifier = (new IdentifierCodec($class, now: IdentifierSamples::now()))->parse($sample['valid']);
    expect($presenter->present($identifier, 'canonical'))->toBe($sample['canonical'])
        ->and($presenter->fromString($class, $sample['normalized'], 'canonical', now: IdentifierSamples::now()))->toBe($sample['canonical']);

    $method = new ReflectionMethod($class, 'format');
    $enum = $method->getParameters()[0]->getType()->getName();
    $mask = null;
    $nativeCount = 0;
    foreach ($enum::cases() as $case) {
        // Expectations call only the existing native contracts, never Presenter.
        $expected = $identifier->format($case);
        expect($presenter->present($identifier, $case))->toBe($expected)
            ->and($presenter->present($identifier, strtolower($case->name)))->toBe($expected);
        if ($case->name === 'Masked') {
            $mask = $expected;
        }
        $nativeCount++;
    }
    expect($nativeCount)->toBeGreaterThanOrEqual(2);
    $expectedMask = $mask ?? str_repeat('*', strlen($sample['canonical']));
    expect($presenter->present($identifier, 'masked'))->toBe($expectedMask)->not->toBe($sample['canonical'])
        ->and($presenter->metadata($identifier))->toBe([])
        ->and($presenter->metadata($identifier, ['type']))->toBe(['type' => Registry::idFor($class)])
        ->and(fn () => $presenter->fromString($class, $sample['invalid']))->toThrow(PresentationException::class)
        ->and(fn () => $presenter->present($identifier, 'invented'))->toThrow(InvalidArgumentException::class);
})->with(presentationSamples());

it('fully redacts an absent native mask using the actual mask primitive', function (): void {
    $identifier = \Stdnum\EU\Vat::parse('DE135792460');
    $shortVat = \Stdnum\RO\Vat::parse('19');
    expect(Mask::window('DE135792460'))->toBe('***********')
        ->and((new IdentifierPresenter())->present($identifier, 'masked'))->toBe('***********')
        ->and($shortVat->format(\Stdnum\RO\VatFormat::Masked))->toBe('**')
        ->and((new IdentifierPresenter())->present($shortVat, 'masked'))->toBe('**');
});

it('accepts null only through its explicitly nullable entry point', function (): void {
    $presenter = new IdentifierPresenter();
    expect($presenter->nullable(null))->toBeNull()
        ->and($presenter->nullable(\Stdnum\RO\Vat::parse('11111110'), 'canonical'))->toBe('11111110')
        ->and(fn () => $presenter->present(null))->toThrow(PresentationException::class)
        ->and(fn () => $presenter->fromString('ro.vat', null))->toThrow(PresentationException::class);
});

it('refuses unregistered objects and does not inspect arbitrary properties or stringify them', function (): void {
    $presenter = new IdentifierPresenter();
    $fake = new class () implements Validator, Stringable {
        public string $secret = '1850327414665';

        public function compact(): string
        {
            throw new LogicException('must not inspect');
        }

        public function value(): string
        {
            throw new LogicException('must not inspect');
        }

        public function __toString(): string
        {
            throw new LogicException('must not stringify');
        }
    };
    foreach (['11111110', null, 11111110, false, [], new stdClass(), $fake] as $value) {
        expect(fn () => $presenter->present($value))->toThrow(PresentationException::class)
            ->and(fn () => $presenter->metadata($value, ['type']))->toThrow(PresentationException::class);
    }
    foreach ([\Stdnum\RO\Cnp\Cnp::parse('1850327414665'), \Stdnum\RO\Vat::parse('11111110'), $fake, 11111110] as $value) {
        expect(fn () => $presenter->fromString('ro.vat', $value))->toThrow(PresentationException::class);
    }
});

it('exposes only requested public registry data and branch facets', function (): void {
    $presenter = new IdentifierPresenter();
    $cnp = \Stdnum\RO\Cnp\Cnp::parse('1850327414665');
    $entry = Registry::resolve('ro.cnp');
    $fields = ['type', 'iso', 'name', 'localName', 'abbreviation', 'kinds'];
    expect($presenter->metadata($cnp, $fields))->toBe([
        'type' => 'ro.cnp', 'iso' => 'RO', 'name' => $entry['name'],
        'localName' => $entry['localName'], 'abbreviation' => $entry['abbreviation'],
        'kinds' => Registry::kindsOf($entry),
    ]);
    expect($presenter->metadata($cnp, ['scheme']))->toBe(['scheme' => null])
        ->and($presenter->metadata(\Stdnum\Global\Iban::fake(country: 'DE', seed: 42), ['scheme']))->toBe(['scheme' => 'global']);
    // ES VAT's corporate branch must not acquire Person from its maximal facets.
    $entity = \Stdnum\ES\Vat::parse('A00000000');
    expect($presenter->metadata($entity, ['kinds']))->toBe(['kinds' => ['vat', 'tax', 'company']]);
    foreach ([['getBirthDate'], ['getGender'], ['getCounty'], ['toArray'], ['value'], ['class'], ['unknown'], [0 => 'type', 2 => 'iso'], ['type' => true]] as $selection) {
        expect(fn () => $presenter->metadata($cnp, $selection))->toThrow(InvalidArgumentException::class);
    }
    expect(json_encode($presenter->metadata($cnp, $fields), JSON_THROW_ON_ERROR))
        ->not->toContain('1850327414665')->not->toContain('birth')->not->toContain('gender')->not->toContain('county');
});

it('validates native formats and parser configuration separately from invalid input', function (): void {
    $presenter = new IdentifierPresenter();
    $vat = \Stdnum\RO\Vat::parse('11111110');
    foreach (['MASKED', '', 'Separated', str_repeat('x', 300), CnpFormat::Masked] as $format) {
        expect(fn () => $presenter->present($vat, $format))->toThrow(InvalidArgumentException::class);
    }
    expect(fn () => $presenter->present(\Stdnum\AT\Vnr::parse('7241010180'), 'separated'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $presenter->fromString('ro.vat', '11111110', options: ['unknown' => true]))->toThrow(InvalidArgumentException::class)
        ->and($presenter->fromString('fi.hetu', '131052-900W', 'canonical', ['allowArtificial' => true]))->toBe('131052-900W');
    foreach (['#', str_repeat('9', 129)] as $invalid) {
        try {
            $presenter->fromString('ro.vat', $invalid);
            test()->fail('invalid identifier accepted');
        } catch (PresentationException $exception) {
            expect($exception->type)->toBe('ro.vat')->and($exception->reason)->toBe($invalid === '#' ? 'invalid_format' : 'input_too_large')
                ->and($exception->getPrevious())->toBeNull()->and(property_exists($exception, 'value'))->toBeFalse();
        }
    }
});

it('rejects arbitrary selectors without autoload or construction', function (): void {
    $loaded = [];
    $loader = static function (string $class) use (&$loaded): void {
        $loaded[] = $class;
    };
    spl_autoload_register($loader);
    try {
        foreach (['NoSuchIdentifier', 'host.secret', '\\Host\\Dangerous', '../secret.php', str_repeat('A', 257)] as $selector) {
            expect(fn () => (new IdentifierPresenter())->fromString($selector, '11111110'))->toThrow(InvalidArgumentException::class);
        }
    } finally {
        spl_autoload_unregister($loader);
    }
    expect($loaded)->toBe([]);
});

it('retains no identifier state or raw debug output', function (): void {
    $presenter = new IdentifierPresenter();
    $presenter->present(\Stdnum\RO\Cnp\Cnp::parse('1850327414665'));
    expect(get_mangled_object_vars($presenter))->toBe([])
        ->and(print_r($presenter, true))->not->toContain('1850327414665');
});

it('protects every presenter input argument in actual exception traces', function (): void {
    $before = ini_set('zend.exception_ignore_args', '0');
    $limit = ini_set('zend.exception_string_param_max_len', '1000000');
    $secret = '1850327414665';
    try {
        foreach ([
            static fn () => (new IdentifierPresenter())->present($secret),
            static fn () => (new IdentifierPresenter())->fromString('ro.cnp', $secret.'#'),
            static fn () => (new IdentifierPresenter())->fromString($secret, $secret),
            static fn () => (new IdentifierPresenter())->fromString('fi.hetu', '131052-308T', options: ['value' => $secret]),
            static fn () => (new IdentifierPresenter())->present(\Stdnum\RO\Cnp\Cnp::parse($secret), $secret),
            static fn () => (new IdentifierPresenter())->metadata(\Stdnum\RO\Cnp\Cnp::parse($secret), [$secret]),
        ] as $operation) {
            try {
                $operation();
                test()->fail('expected failure');
            } catch (PresentationException|InvalidArgumentException $exception) {
                expect($exception->getMessage())->not->toContain($secret)
                    ->and($exception->getPrevious())->toBeNull();
                $count = 0;
                foreach ($exception->getTrace() as $frame) {
                    if (! str_starts_with($frame['class'] ?? '', 'Stdnum\\')) {
                        continue;
                    }
                    $count++;
                    foreach ($frame['args'] ?? [] as $argument) {
                        expect($argument instanceof SensitiveParameterValue || ! str_contains(print_r($argument, true), $secret))->toBeTrue();
                    }
                }
                expect($count)->toBeGreaterThan(0);
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $before);
        ini_set('zend.exception_string_param_max_len', $limit);
    }
});

enum PresenterFixtureFormat
{
    case Raw;
    case Masked;
}

final readonly class PresenterBrokenMaskFixture implements Validator, \Stdnum\Contract\Formattable
{
    public function __construct(#[\SensitiveParameter] private string $mode)
    {
    }

    public function value(): string
    {
        return '1850327414665';
    }

    public function compact(): string
    {
        return '1850327414665';
    }

    public function format(PresenterFixtureFormat $format = PresenterFixtureFormat::Raw): string
    {
        return match ($this->mode) {
            'empty' => '',
            'raw_with_marker' => $this->compact().'*',
            'throw' => throw new RuntimeException('1850327414665'),
            default => $this->compact(),
        };
    }
}

it('fails closed when an allowlisted native masking branch is broken', function (): void {
    $entries = Registry::all();
    $entries[] = [
        'class' => PresenterBrokenMaskFixture::class, 'id' => 'ro.presentation_probe',
        'iso' => 'RO', 'kind' => 'person', 'name' => 'Synthetic presentation failure probe',
        'localName' => null, 'abbreviation' => null,
    ];
    (new ReflectionProperty(Registry::class, 'entries'))->setValue(null, $entries);
    $presenter = new IdentifierPresenter();
    foreach (['raw', 'raw_with_marker', 'empty', 'throw'] as $mode) {
        try {
            $presenter->present(new PresenterBrokenMaskFixture($mode), 'masked');
            test()->fail('broken mask must never disclose canonical input');
        } catch (PresentationException $exception) {
            expect($exception->reason)->toBe('presentation_failed')
                ->and($exception->getPrevious())->toBeNull()
                ->and($exception->getMessage())->not->toContain('1850327414665');
        }
    }
    expect($presenter->present(new PresenterBrokenMaskFixture('throw'), 'canonical'))->toBe('1850327414665');
});
