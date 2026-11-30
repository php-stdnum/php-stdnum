<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\Global\PaymentCardPan;
use Stdnum\Global\Sscc;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\MX\Clabe;
use Stdnum\NZ\BankAccount;
use Stdnum\Registry\Registry;

// Independently constructed decimal strings satisfy Banxico Annex4's CLABE
// congruence and, in some rows, the distinct Luhn/GS1 equations. They imply no
// bank allocation, card/account/logistics-unit existence or holder identity.
it('retains distinct CLABE PAN and SSCC readings without inventing a winner', function (string $value, bool $pan, bool $sscc): void {
    expect(class_exists(Clabe::class))->toBeTrue();
    expect(Clabe::check($value))->toBeNull()
        ->and(PaymentCardPan::isValid($value))->toBe($pan)
        ->and(Sscc::isValid($value))->toBe($sscc);
    $detector = new Detector();
    $bankLeaders = $pan ? [PaymentCardPan::class, Clabe::class] : [Clabe::class];
    $bank = $detector->detect($value, Scope::kind(Kind::Bank));
    expect(array_column($bank->all(), 'id'))->toBe([...$bankLeaders, BankAccount::class])
        ->and(array_column($bank->top(), 'id'))->toBe($bankLeaders)
        ->and($bank->isAmbiguous())->toBe($pan)
        ->and($bank->best()?->id)->toBe($pan ? null : Clabe::class);

    $nz = $bank->all()[count($bankLeaders)];
    expect($nz->iso)->toBe(Iso::NZ)->and($nz->matchedFacet)->toBe(Kind::Bank)
        ->and($nz->corroborations)->toBe([])->and($nz->confidence())->toBe(0)
        ->and($nz->parsed?->compact())->toBe($value);

    $globalIds = array_values(array_filter([$pan ? PaymentCardPan::class : null, $sscc ? Sscc::class : null]));
    expect(array_column($detector->detect($value, Scope::global())->all(), 'id'))->toBe($globalIds);
    $all = $detector->detect($value, Scope::everything());
    expect(array_column($all->all(), 'id'))->toBe([...$globalIds, Clabe::class, \Stdnum\BO\Ci::class, \Stdnum\CR\Cpj::class, \Stdnum\NG\Rc::class, BankAccount::class, \Stdnum\PY\Cedula::class])
        ->and($all->isAmbiguous())->toBeTrue()
        ->and($all->best())->toBeNull();

    $mexico = $detector->detect($value, Scope::country(Iso::MX));
    expect(array_column($mexico->all(), 'id'))->toBe([Clabe::class]);
    $candidate = $mexico->best();
    expect($candidate?->iso)->toBe(Iso::MX)->and($candidate?->scheme())->toBeNull()
        ->and($candidate?->kind)->toBe(Kind::Bank)->and($candidate?->kinds)->toBe([Kind::Bank])
        ->and($candidate?->corroborations)->toBe([Corroboration::Checksum])
        ->and($candidate?->confidence())->toBe(1)->and($candidate?->parsed?->compact())->toBe($value);
})->with([
    'CLABE checksum only' => ['002180000000000012', false, false],
    'CLABE and PAN' => ['002180000000000164', true, false],
    'CLABE and SSCC' => ['002180000000000009', false, true],
    'CLABE PAN and SSCC' => ['002180000000000313', true, true],
]);

it('keeps CLABE out of unrelated national and nonbank facets', function (): void {
    expect(class_exists(Clabe::class))->toBeTrue();
    $detector = new Detector();
    $value = '002180032240946700';
    expect(array_column(Registry::byIso(Iso::MX), 'id'))->toBe(['mx.clabe', 'mx.codigo_postal', 'mx.curp', 'mx.passport', 'mx.rfc']);
    foreach ([Scope::country(Iso::US), Scope::country(Iso::RO), Scope::country(Iso::GB)] as $scope) {
        expect(array_column($detector->detect($value, $scope)->all(), 'id'))->not->toContain(Clabe::class);
    }
    foreach (Kind::cases() as $kind) {
        $ids = array_column($detector->detect($value, Scope::kind($kind))->all(), 'id');
        expect(in_array(Clabe::class, $ids, true))->toBe($kind === Kind::Bank);
    }
    foreach (['076401251', '1850314011238', '100000008', 'AB123456A', 'DE44000000010000000001', 'ABCDBE22'] as $nationalOrGlobal) {
        expect(Clabe::isValid($nationalOrGlobal))->toBeFalse()
            ->and(array_column($detector->detect($nationalOrGlobal, Scope::everything())->all(), 'id'))->not->toContain(Clabe::class);
    }
});
