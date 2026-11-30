<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\ProvenanceDoc;

/*
 * The "Provenance of enforced constants" block is generated from
 * Stdnum\Registry\Provenance; this fails when the committed document differs from
 * what `composer generate-provenance` writes.
 */

it('keeps the published provenance block in sync with the registry (run composer generate-provenance)', function (): void {
    $document = (string) file_get_contents(__DIR__.'/../../PROVENANCE.md');
    $committed = (new ProvenanceDoc())->extractBlock($document);

    expect($committed)->not->toBeNull()
        ->and($committed)->toBe((new ProvenanceDoc())->render());
});
