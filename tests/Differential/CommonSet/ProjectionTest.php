<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\Registry;
use Stdnum\Tests\Differential\CommonSet\Projection;

it('projects exactly the requested registered classes without accepting a missing member', function (): void {
    expect(class_exists(Projection::class))->toBeTrue();
    $before = Registry::all();
    try {
        $receipt = Projection::apply([Stdnum\RO\Cnp\Cnp::class], dirname(__DIR__, 3));
        expect(array_column(Registry::all(), 'class'))->toBe([Stdnum\RO\Cnp\Cnp::class])
            ->and($receipt['selected'])->toBe([Stdnum\RO\Cnp\Cnp::class])
            ->and($receipt['original_count'])->toBe(count($before));
        expect(fn () => Projection::apply([Stdnum\PL\Pesel\Pesel::class], dirname(__DIR__, 3)))->toThrow(RuntimeException::class);
    } finally {
        Registry::flush();
    }
});

it('refuses an empty duplicated unregistered or escaping comparison population', function (): void {
    expect(class_exists(Projection::class))->toBeTrue();
    foreach ([[], [Stdnum\RO\Cnp\Cnp::class, Stdnum\RO\Cnp\Cnp::class], ['Unregistered\\Target']] as $classes) {
        expect(fn () => Projection::apply($classes, dirname(__DIR__, 3)))->toThrow(RuntimeException::class);
    }
    expect(fn () => Projection::apply([Stdnum\RO\Cnp\Cnp::class], sys_get_temp_dir()))->toThrow(RuntimeException::class);
});

it('selects original rows while preserving the complete actual runtime registry', function (): void {
    expect(method_exists(Projection::class, 'select'))->toBeTrue();
    $original = Registry::all();
    $selection = Projection::select([Stdnum\EU\Vat::class], dirname(__DIR__, 3));
    expect($selection['selected'])->toBe([Stdnum\EU\Vat::class])
        ->and(array_column($selection['entries'], 'class'))->toBe([Stdnum\EU\Vat::class])
        ->and(Registry::all())->toBe($original)
        ->and(array_column(Registry::all(), 'class'))->toContain(Stdnum\NO\Vat::class);
});
