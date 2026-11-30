<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Differential\Arm;

it('discovers the generated map and reports a missing Doctrine installation without loading its types', function (): void {
    $arm = new Arm(dirname(__DIR__, 2), 'core-only');
    $code = $arm->bootstrapCode().<<<'PHP'

        $autoloaded = [];
        spl_autoload_register(static function (string $class) use (&$autoloaded): void {
            if (str_starts_with($class, 'Doctrine\\')) { $autoloaded[] = $class; }
        });
        $map = \Stdnum\Doctrine\IdentifierTypeRegistry::typeMap();
        $expectedNames = array_map(static fn (string $id): string => 'stdnum_'.str_replace('.', '_', $id), array_column(\Stdnum\Registry\Registry::all(), 'id'));
        if (array_keys($map) !== $expectedNames || $autoloaded !== []) {
            throw new RuntimeException('Configuration discovery loaded optional dependencies or lost types.');
        }
        try {
            \Stdnum\Doctrine\IdentifierTypeRegistry::registerAll();
            throw new RuntimeException('A missing optional Doctrine installation was accepted.');
        } catch (LogicException $exception) {
            if ($exception->getMessage() !== 'Install doctrine/dbal before registering identifier types.') {
                throw $exception;
            }
        }
        foreach (get_declared_classes() as $class) {
            if (str_starts_with($class, 'Doctrine\\') || str_starts_with($class, 'Stdnum\\Doctrine\\Types\\')) {
                throw new RuntimeException('A Doctrine type loaded without the optional host.');
            }
        }
        echo 'complete mappings; missing host reported safely';
        PHP;
    expect(Arm::runPhp($code))->toBe('complete mappings; missing host reported safely');
});
