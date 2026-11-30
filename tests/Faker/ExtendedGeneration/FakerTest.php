<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Registry\Registry;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

dataset('extended generation profiles', [
    'A ee.registrikood' => ['ee.registrikood', '/\A[0-9]{8}\z/D'],
    'A sk.ico' => ['sk.ico', '/\A[0-9]{8}\z/D'],
    'A de.w_idnr' => ['de.w_idnr', '/\ADE[0-9]{9}00001\z/D'],
    'A ma.ice' => ['ma.ice', '/\A[0-9]{15}\z/D'],
    'A md.idno' => ['md.idno', '/\A1012001[0-9]{6}\z/D'],
    'A ua.edrpou' => ['ua.edrpou', '/\A[0-9]{8}\z/D'],
    'A sg.uen' => ['sg.uen', '/\A[0-9]{8}[A-Z]\z/D'],
    'A sn.ninea' => ['sn.ninea', '/\A[0-9]{9}\z/D'],
    'A ba.jib' => ['ba.jib', '/\A4200[0-9]{5}000[0-9]\z/D'],
    'B ad.nrt' => ['ad.nrt', '/\AA7[0-9]{5}[A-Z]\z/D'],
    'B al.nipt' => ['al.nipt', '/\AK1130100[1-9][A-Z]\z/D'],
    'B ai.tin' => ['ai.tin', '/\A2[0-9]{9}\z/D'],
    'B am.tin' => ['am.tin', '/\A[0-9]{8}\z/D'],
    'B ar.cuit' => ['ar.cuit', '/\A30[0-9]{9}\z/D'],
    'B do.rnc' => ['do.rnc', '/\A1[0-9]{8}\z/D'],
    'B gt.nit' => ['gt.nit', '/\A[0-9]{7}[0-9K]\z/D'],
    'B uy.rut' => ['uy.rut', '/\A22[0-9]{6}001[0-9]\z/D'],
    'B ve.rif' => ['ve.rif', '/\AJ[0-9]{9}\z/D'],
    'C in.pan' => ['in.pan', '/\A[A-Z]{3}CA(?!0000)[0-9]{4}[A-Z]\z/D'],
    'C in.tan' => ['in.tan', '/\AMUMN(?!00000)[0-9]{5}[A-Z]\z/D'],
    'C mk.edb' => ['mk.edb', '/\A403[0-9]{10}\z/D'],
    'C mz.nuit' => ['mz.nuit', '/\A4[0-9]{8}\z/D'],
    'C ph.tin' => ['ph.tin', '/\A0[0-9]{8}\z/D'],
    'C sc.tin' => ['sc.tin', '/\A[0-9]{9}\z/D'],
    'C tn.mf' => ['tn.mf', '/\A[0-9]{7}[A-Z]\z/D'],
    'C tr.vkn' => ['tr.vkn', '/\A(?!000)[0-9]{10}\z/D'],
    'C eu.oss' => ['eu.oss', '/\AEU040[0-9]{6}\z/D'],
    'D af.passport' => ['af.passport', '/\AO[0-9]{7}\z/D'],
    'D do.passport' => ['do.passport', '/\ASC[0-9]{7}\z/D'],
    'D fj.passport' => ['fj.passport', '/\A[0-9]{6}\z/D'],
    'D jm.passport' => ['jm.passport', '/\AA[0-9]{7}\z/D'],
    'D py.passport' => ['py.passport', '/\AA0[0-9]{5}\z/D'],
    'D be.eid' => ['be.eid', '/\A595[0-9]{9}\z/D'],
    'D bd.nid' => ['bd.nid', '/\A[0-9]{10}\z/D'],
    'D np.nid' => ['np.nid', '/\A[0-9]{10}\z/D'],
    'D in.epic' => ['in.epic', '/\AABC[0-9]{7}\z/D'],
    'E ba.jmbg' => ['ba.jmbg', '/\A(?:0[1-9]|[12][0-9])0201611[0-4][0-9]{3}\z/D'],
    'E cu.ni' => ['cu.ni', '/\A0402(?:0[1-9]|[12][0-9])6[0-9]{2}0[0-9]\z/D'],
    'E ec.ci' => ['ec.ci', '/\A30[0-9]{8}\z/D'],
    'E gt.cui' => ['gt.cui', '/\A[0-9]{9}0101\z/D'],
    'E lk.nic' => ['lk.nic', '/\A1985[0-9]{8}\z/D'],
    'E mu.nid' => ['mu.nid', '/\AA(?:0[1-9]|[12][0-9])0284[0-9]{6}[0-9A-Z]\z/D'],
    'E sa.national_id' => ['sa.national_id', '/\A1[0-9]{9}\z/D'],
    'E th.pin' => ['th.pin', '/\A11001[0-9]{8}\z/D'],
    'E sv.nit' => ['sv.nit', '/\A0614(?:0[1-9]|[12][0-9])0204[0-9]{4}\z/D'],
    'F ae.emirates_id' => ['ae.emirates_id', '/\A7841945[0-9]{8}\z/D'],
    'F ao.bi' => ['ao.bi', '/\A[0-9]{9}[A-Z]{2}[0-9]{3}\z/D'],
    'F do.cedula' => ['do.cedula', '/\A001[0-9]{8}\z/D'],
    'F mz.bi' => ['mz.bi', '/\A1101[0-9]{8}[A-Z]\z/D'],
    'F es.nss' => ['es.nss', '/\A011[0-9]{9}\z/D'],
    'F ua.rntrc' => ['ua.rntrc', '/\A[0-9]{10}\z/D'],
    'F uy.nie' => ['uy.nie', '/\A9[0-9]{8}\z/D'],
    'F es.cae' => ['es.cae', '/\AES00002DP[0-9]{3}[A-Z]\z/D'],
    'F eu.banknote' => ['eu.banknote', '/\AS0[0-9]{10}\z/D'],
]);

it('reproduces the documented synthetic components and independent seed stream', function (string $id, string $pattern): void {
    $class = Registry::resolve($id)['class'];
    $row = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR)[$id];
    foreach ($row['anchors'] as [$seed, $expected]) {
        expect(preg_match($pattern, $expected))->toBe(1)
            ->and($class::check($expected))->toBeNull();
    }
    expect(is_a($class, Fakeable::class, true))->toBeTrue();

    $clock = isset($row['clocks']) ? new DateTimeImmutable('2026-06-15 00:01 +14:00') : new class () extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('Dateless generation inspected its reference day.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('Dateless generation inspected its reference timestamp.');
        }
    };
    if (isset($row['clocks'])) {
        foreach ($row['clocks'] as [$date, $seed, $expected]) {
            foreach ([' 00:01 +14:00', ' 23:59 -11:00'] as $offsetTime) {
                $boundary = new DateTimeImmutable($date.$offsetTime);
                expect(Outcome::of(fn () => $class::fake(seed: $seed, now: $boundary)->compact() === $expected))->toBeTrue()
                    ->and($class::check($expected))->toBeNull();
            }
        }
        $early = new DateTimeImmutable($row['refusal_day'].' 23:59 -11:00');
        foreach ([['seed' => 42], ['seed' => null], []] as $arguments) {
            mt_srand(7425);
            $undisturbed = [mt_rand(), mt_rand()];
            mt_srand(7425);
            expect(fn () => $class::fake(...[...$arguments, 'now' => $early]))->toThrow(InvalidArgumentException::class)
                ->and([mt_rand(), mt_rand()])->toBe($undisturbed);
        }
    }
    foreach ($row['anchors'] as [$seed, $expected]) {
        $result = Outcome::of(fn () => $class::fake(seed: $seed, now: $clock));
        expect($result)->toBeInstanceOf($class)
            ->and($result->compact() === $expected)->toBeTrue();
    }
    $digest = hash_init('sha256');
    for ($seed = 0; $seed < 2000; $seed++) {
        $number = Outcome::of(fn () => $class::fake(seed: $seed, now: $clock));
        expect($number)->toBeInstanceOf($class);
        $raw = $number->compact();
        expect(preg_match($pattern, $raw))->toBe(1)
            ->and($class::check($raw))->toBeNull();
        hash_update($digest, $raw."\n");
    }
    expect(hash_final($digest))->toBe($row['sweep_sha256']);

    foreach ([-42, 0, 42, 4294967338, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(4253);
        $undisturbed = [mt_rand(), mt_rand()];
        mt_srand(4253);
        $number = $class::fake(seed: $seed, now: $clock);
        $wrapped = $class::fake(seed: $seed & 0xFFFFFFFF, now: $clock);
        expect($number->compact() === $wrapped->compact())->toBeTrue()
            ->and([mt_rand(), mt_rand()])->toBe($undisturbed);
    }
    foreach ([[], ['seed' => null], ['now' => $clock], [null, $clock]] as $arguments) {
        mt_srand(8701);
        $selected = mt_rand(0, 0x7FFFFFFF);
        $following = [mt_rand(), mt_rand()];
        mt_srand(8701);
        $number = $class::fake(...$arguments);
        expect([mt_rand(), mt_rand()])->toBe($following)
            ->and($number->compact() === $class::fake(seed: $selected, now: $arguments['now'] ?? $arguments[1] ?? null)->compact())->toBeTrue();
    }

    $raw = $number->compact();
    $protected = ! in_array($id, ['ee.registrikood', 'in.pan', 'eu.banknote'], true);

    expect($number instanceof SensitiveIdentifier)->toBe($protected)
        ->and($number->format() === $raw)->toBeTrue()
        ->and((string) $number === $raw)->toBeTrue()
        ->and(json_decode(json_encode($number, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR) === $raw)->toBeTrue();
    if ($protected) {
        expect($number->__debugInfo())->toBe([])
            ->and(unserialize(serialize($number))->compact())->toBe($number->compact());
    }
})->with('extended generation profiles');
