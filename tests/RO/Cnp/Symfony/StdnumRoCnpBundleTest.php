<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Symfony\CnpConstraintValidator;
use Stdnum\RO\Cnp\Symfony\DependencyInjection\StdnumRoCnpExtension;
use Stdnum\RO\Cnp\Symfony\StdnumRoCnpBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;

beforeEach(function (): void {
    if (!class_exists(ContainerBuilder::class)
        || !class_exists(\Symfony\Component\HttpKernel\Bundle\Bundle::class)
    ) {
        $this->markTestSkipped('Symfony DependencyInjection / HttpKernel not installed; bundle tests skipped.');
    }
});

it('Bundle::getContainerExtension resolves StdnumRoCnpExtension by convention', function (): void {
    $bundle = new StdnumRoCnpBundle();
    expect($bundle->getContainerExtension())->toBeInstanceOf(StdnumRoCnpExtension::class);
});

it('Extension::load registers CnpConstraintValidator with the validator tag', function (): void {
    $container = new ContainerBuilder();
    $ext = new StdnumRoCnpExtension();
    $ext->load([], $container);

    expect($container->hasDefinition(CnpConstraintValidator::class))->toBeTrue();
    $def = $container->getDefinition(CnpConstraintValidator::class);
    expect($def->getTag('validator.constraint_validator'))->not->toBeEmpty();
    expect($def->isPublic())->toBeFalse();
});

it('Bundle::build does not throw on an empty container', function (): void {
    $bundle = new StdnumRoCnpBundle();
    $container = new ContainerBuilder();
    $bundle->build($container);
    expect($container)->toBeInstanceOf(ContainerBuilder::class);
});
