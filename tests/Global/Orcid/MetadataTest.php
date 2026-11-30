<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\Doctrine\TypeGenerator;
use Stdnum\Global\Isni;
use Stdnum\Global\Orcid;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Scheme;
use Stdnum\Verification\ExistenceVerifiable;

it('registers distinct ORCID public identity without changing existing taxonomy or national scopes', function (): void {
    expect(array_column(Kind::cases(), 'value'))->toBe([
        'person', 'company', 'tax', 'vat', 'bank', 'security', 'product', 'recording', 'musical_work', 'public_identity', 'audiovisual_work', 'object', 'customs', 'document', 'postal_routing', 'economic_activity',
    ]);
    $rows = array_column(Registry::all(), null, 'id');
    expect($rows)->toHaveKey('global.orcid');
    expect($rows['global.orcid'])->toBe([
        'class' => Orcid::class, 'iso' => null, 'scheme' => 'global',
        'kind' => 'public_identity', 'name' => 'Open Researcher and Contributor ID',
        'localName' => null, 'abbreviation' => 'ORCID', 'id' => 'global.orcid',
    ])
        ->and(array_column(Scope::global()->resolve(), 'id'))->toContain('global.orcid')
        ->and(array_column(Registry::byKind(Kind::PublicIdentity), 'id'))->toBe(['global.isil', 'global.isni', 'global.orcid', 'global.ror', 'nl.brin'])
        ->and(array_column(Scope::kind(Kind::PublicIdentity)->resolve(), 'id'))->toBe(['global.isil', 'global.isni', 'global.orcid', 'global.ror', 'nl.brin']);
    foreach ([Kind::Person, Kind::Company, Kind::Tax, Kind::Vat, Kind::Product, Kind::MusicalWork, Kind::Recording] as $kind) {
        expect(array_column(Registry::byKind($kind), 'id'))->not->toContain('global.orcid');
    }
    expect(interface_exists(ExistenceVerifiable::class))->toBeTrue();
    expect(is_subclass_of(Orcid::class, ExistenceVerifiable::class))->toBeFalse();
    expect((new TypeGenerator())->definitions([$rows['global.orcid']]))->toBe(['stdnum_global_orcid' => [
        'id' => 'global.orcid', 'class' => Orcid::class, 'type' => 'Stdnum\\Doctrine\\Types\\Generated\\GlobalOrcidType',
    ]]);
});

it('reports ISNI ORCID compact overlap as equal evidence without conversion or ranking preference', function (): void {
    $detector = new Detector();
    $raw = '000000000000001X';
    foreach ([Scope::global(), Scope::kind(Kind::PublicIdentity), Scope::everything()] as $scope) {
        $result = $detector->detect($raw, $scope);
        $matches = array_values(array_filter($result->all(), static fn ($candidate): bool => in_array($candidate->id, [Isni::class, Orcid::class], true)));
        expect(array_column($matches, 'id'))->toBe([Isni::class, Orcid::class]);
        foreach ($matches as $candidate) {
            expect($candidate->confidence())->toBe(1)->and($candidate->corroborations)->toBe([Corroboration::Checksum])
                ->and($candidate->kind)->toBe(Kind::PublicIdentity)->and($candidate->kinds)->toBe([Kind::PublicIdentity])
                ->and($candidate->scheme())->toBe(Scheme::Global)->and($candidate->parsed->compact())->toBe($raw);
        }
        expect($result->best())->toBeNull();
    }
    $uri = $detector->detect('https://orcid.org/0000-0000-0000-001X', Scope::global());
    expect(array_column($uri->all(), 'id'))->toBe([Orcid::class])->and($uri->best()?->id)->toBe(Orcid::class);
});
