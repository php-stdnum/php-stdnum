<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\CZ\Rc as CzechRc;
use Stdnum\Detection\Candidate;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\Global\Gtin12;
use Stdnum\Global\Gtin13;
use Stdnum\Global\Gtin14;
use Stdnum\Global\Imei;
use Stdnum\Global\Imeisv;
use Stdnum\Global\Isbn10;
use Stdnum\Global\PaymentCardPan;
use Stdnum\Global\PaymentCardPanFormat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\NZ\BankAccount;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\Scheme;
use Stdnum\SK\Rc as SlovakRc;
use Stdnum\Tests\RO\Cnp\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

it('registers PAN as one sensitive global Bank identity without national or existence capabilities', function (): void {
    expect(class_exists(PaymentCardPan::class))->toBeTrue();
    expect(array_column(Registry::all(), 'id'))->toContain('global.payment_card_pan');
    $entry = Registry::resolve('global.payment_card_pan');
    expect($entry['class'])->toBe(PaymentCardPan::class)->and($entry['iso'])->toBeNull()
        ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['bank'])
        ->and(Registry::resolve(PaymentCardPan::class))->toBe($entry)
        ->and(Registry::idFor(PaymentCardPan::class))->toBe('global.payment_card_pan')
        ->and(array_column(Scope::global()->resolve(), 'id'))->toContain('global.payment_card_pan')
        ->and(is_a(PaymentCardPan::class, SensitiveIdentifier::class, true))->toBeTrue()
        ->and(is_a(PaymentCardPan::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(PaymentCardPan::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.payment_card_pan', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Bank);
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.payment_card_pan');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.payment_card_pan');
    }
});

it('requires exact PAN codec identity and masks presentation unless canonical disclosure is explicit', function (): void {
    $raw = '000000000000000'; // Independently zero-sum synthetic code, no actual card/device claim.
    $codec = new IdentifierCodec('global.payment_card_pan');
    $pan = $codec->parse($raw);
    $presenter = new IdentifierPresenter();
    expect($pan)->toBeInstanceOf(PaymentCardPan::class)->and($codec->parse($pan)::class)->toBe(PaymentCardPan::class)
        ->and($codec->parse($pan)->compact())->toBe($raw)
        ->and($presenter->present($pan, 'masked'))->toBe('***********0000')
        ->and($presenter->present($pan, 'canonical'))->toBe($raw)
        ->and($presenter->present($pan, PaymentCardPanFormat::Raw))->toBe($raw)
        ->and($presenter->metadata($pan, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => 'global.payment_card_pan', 'iso' => null, 'scheme' => 'global', 'kinds' => ['bank'],
        ]);
    foreach ([['global.payment_card_pan', Imei::parse($raw)], ['global.imei', $pan]] as [$id, $other]) {
        try {
            (new IdentifierCodec($id))->parse($other);
            test()->fail('A numeric collision must retain its selected identifier class.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($raw);
        }
    }
    expect(fn () => $codec->parse(0))->toThrow(InputTypeException::class);
});

it('retains numeric namespace collisions without inventing payment membership or hiding old payloads', function (int $length, string $otherClass): void {
    $raw = str_repeat('0', $length); // Independent zero arithmetic; no assignment/brand inference.
    $detector = new Detector();
    foreach ([Scope::global(), Scope::everything()] as $scope) {
        $list = $detector->detect($raw, $scope, new DateTimeImmutable('2026-11-11'));
        $byId = array_column($list->all(), null, 'id');
        expect($byId)->toHaveKeys([PaymentCardPan::class, $otherClass]);
        $pan = $byId[PaymentCardPan::class];
        expect($pan->iso)->toBeNull()->and($pan->scheme())->toBe(Scheme::Global)
            ->and($pan->kind)->toBe(Kind::Bank)->and($pan->kinds)->toBe([Kind::Bank])
            ->and($pan->corroborations)->toBe([Corroboration::Checksum])->and($pan->confidence())->toBe(1)
            ->and($pan->parsed)->toBeInstanceOf(PaymentCardPan::class)
            ->and($pan->parsed?->compact())->toBe($raw)
            ->and(json_encode($pan))->toContain($raw);
        // Existing numeric identifier JSON remains canonical: broad detection is not a PAN-safe output boundary.
        expect($byId[$otherClass]->parsed)->toBeInstanceOf($otherClass)
            ->and($byId[$otherClass]->parsed?->compact())->toBe($raw)
            ->and(json_encode($byId[$otherClass]->parsed))->toBe('"'.$raw.'"');
        if ($otherClass === Imeisv::class) {
            expect($byId[$otherClass]->confidence())->toBe(0);
            if ($scope->isEverything()) {
                expect($byId)->toHaveKey(\Stdnum\ID\Npwp::class)
                    ->and($list->best())->toBeNull()->and($list->isAmbiguous())->toBeTrue();
            } else {
                expect($list->best()?->id)->toBe(PaymentCardPan::class)->and($list->isAmbiguous())->toBeFalse();
            }
        } else {
            expect($list->best())->toBeNull()->and($list->isAmbiguous())->toBeTrue();
        }
    }
    $bank = $detector->detect($raw, Scope::kind(Kind::Bank));
    $bankIds = in_array($length, [15, 16], true) ? [PaymentCardPan::class, BankAccount::class] : [PaymentCardPan::class];
    expect(array_column($bank->all(), 'id'))->toBe($bankIds)
        ->and($bank->best()?->id)->toBe(PaymentCardPan::class)
        ->and($bank->best()?->matchedFacet)->toBe(Kind::Bank);
})->with([
    [10, Isbn10::class], [12, Gtin12::class], [13, Gtin13::class],
    [14, Gtin14::class], [15, Imei::class], [16, Imeisv::class],
]);

it('preserves the existing Czech Slovak and Romanian witnesses that fail PAN arithmetic', function (): void {
    $detector = new Detector();
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO);
    foreach ([['7103194175', [CzechRc::class, SlovakRc::class]],
        [TestVectors::VALID_CNPS['S=1 M 1985 Alba 01'], [Cnp::class]]] as [$raw, $expected]) {
        expect(PaymentCardPan::isValid($raw))->toBeFalse();
        $list = $detector->detect($raw, Scope::everything(), $now);
        $ids = array_column($list->all(), 'id');
        expect($ids)->not->toContain(PaymentCardPan::class);
        foreach ($expected as $class) {
            $matches = array_values(array_filter($list->all(), static fn (Candidate $candidate): bool => $candidate->id === $class));
            expect($matches)->toHaveCount(1)->and($matches[0]->parsed?->compact())->toBe($raw);
        }
    }
});
