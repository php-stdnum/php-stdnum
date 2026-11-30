<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Differential\IncrementFakers;

it('compares the exact national VAT delegate expansion against independent expectations', function (string $change, bool $expected): void {
    $entries = [
        ['id' => 'cy.vat', 'class' => 'CyVat', 'iso' => 'CY'],
        ['id' => 'de.vat', 'class' => 'DeVat', 'iso' => 'DE'],
        ['id' => 'eu.vat', 'class' => Stdnum\EU\Vat::class, 'iso' => 'EU'],
        ['id' => 'mt.vat', 'class' => 'MtVat', 'iso' => 'MT'],
        ['id' => 'xx.old', 'class' => 'Other', 'iso' => null],
    ];
    $oldFakers = ['DeVat', Stdnum\EU\Vat::class, 'Other'];
    $national = Stdnum\Contract\NationalVatNumber::class;
    $interfaces = ['CyVat' => [$national], 'DeVat' => [$national], 'MtVat' => [$national], 'Other' => []];
    $members = ['DE', 'CY', 'MT'];
    $baseline = $policies = $profiles = [];
    foreach ($entries as $entry) {
        $id = $entry['id'];
        $active = in_array($entry['class'], $oldFakers, true);
        $profiles[$id] = ['type' => $id, 'quality_levels' => ['CONTROL_CONSTRAINED'], 'control_applicability' => 'ALL', 'source_reference' => $id.'.md'];
        $policies[] = ['id' => $id, 'source_reference' => $id.'.md', 'formation_rules' => [], 'control_rules' => [['evidence_grade' => 'CORROBORATED']], 'control_applicability' => 'ALL'];
        $baseline[] = $entry + [
            'fakeable' => $active, 'missing_generation_reason' => $active ? null : 'held', 'quality_levels' => $active ? ['CONTROL_CONSTRAINED'] : [],
            'parser_acceptance' => 'original', 'source_reference' => $id.'.md', 'control_applicability' => $active ? 'ALL' : 'UNKNOWN',
            'assignment' => ['issued' => false], 'delegate_profiles' => [],
        ];
    }
    $baseline[2]['delegate_profiles'] = ['DE' => $profiles['de.vat']];
    $head = $baseline;
    $ids = [];
    if ($change !== 'intact') {
        $ids = ['cy.vat', 'mt.vat'];
        foreach ([0, 3] as $index) {
            $head[$index]['fakeable'] = true;
            $head[$index]['missing_generation_reason'] = null;
            $head[$index]['quality_levels'] = ['CONTROL_CONSTRAINED'];
            $head[$index]['control_applicability'] = 'ALL';
        }
        $head[2]['delegate_profiles'] = ['CY' => $profiles['cy.vat'], 'DE' => $profiles['de.vat'], 'MT' => $profiles['mt.vat']];
    }
    switch ($change) {
        case 'all stale':
            $head[2]['delegate_profiles'] = $baseline[2]['delegate_profiles'];
            break;
        case 'missing new':
            unset($head[2]['delegate_profiles']['MT']);
            break;
        case 'missing old':
            unset($head[2]['delegate_profiles']['DE']);
            break;
        case 'changed old':
            $head[2]['delegate_profiles']['DE']['source_reference'] = 'changed';
            break;
        case 'extra':
            $head[2]['delegate_profiles']['XX'] = $profiles['xx.old'];
            break;
        case 'wrong new':
            $head[2]['delegate_profiles']['CY']['quality_levels'] = ['LEXICAL_ONLY'];
            break;
        case 'outside EU':
            $members = ['DE', 'CY'];
            break;
        case 'not national VAT':
            $interfaces['MtVat'] = [];
            break;
        case 'coordinated error':
            $head[2]['delegate_profiles']['CY']['control_applicability'] = $head[0]['control_applicability'] = 'NONE';
            break;
        case 'changed facade':
            $head[2]['parser_acceptance'] = 'changed';
            break;
        case 'changed unrelated':
            $head[4]['parser_acceptance'] = 'changed';
            break;
        case 'already Fakeable':
            $ids[] = 'de.vat';
            break;
    }

    $diagnostics = [];
    set_error_handler(static function (int $level, string $message) use (&$diagnostics): bool {
        $diagnostics[] = $message;

        return true;
    });
    try {
        $matches = IncrementFakers::metadataMatch(
            ['rows' => $baseline],
            ['rows' => $head],
            $entries,
            $oldFakers,
            $ids,
            $interfaces,
            $members,
            $policies
        );
    } finally {
        restore_error_handler();
    }
    expect($diagnostics)->toBe([])->and($matches)->toBe($expected);
})->with([
    ['intact', true], ['accurate', true], ['all stale', false], ['missing new', false], ['missing old', false],
    ['changed old', false], ['extra', false], ['wrong new', false], ['coordinated error', false],
    ['not national VAT', false], ['outside EU', false], ['changed facade', false], ['changed unrelated', false], ['already Fakeable', false],
]);
