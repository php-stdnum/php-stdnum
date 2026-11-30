<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Integration\DoctrineApplication\EntityFixtureGenerator;
use Stdnum\Tests\Integration\SymfonyApplication\AttributeFixtureGenerator;
use Stdnum\Tests\Integration\SymfonyApplication\SerializerFixtureGenerator;

require_once __DIR__.'/symfony/AttributeFixtureGenerator.php';
require_once __DIR__.'/symfony/SerializerFixtureGenerator.php';
require_once __DIR__.'/doctrine/EntityFixtureGenerator.php';

it('keeps complete Symfony attribute fixture bytes for every registered type', function (): void {
    expect(file_get_contents(__DIR__.'/symfony/RegisteredSubmission.generated.php'))->toBe(AttributeFixtureGenerator::generate());
});

it('keeps complete Symfony nullable DTO bytes for every registered type', function (): void {
    expect(file_get_contents(__DIR__.'/symfony/RegisteredIdentifiers.generated.php'))->toBe(SerializerFixtureGenerator::generate());
});

it('keeps complete Doctrine ORM entity bytes for every registered type', function (): void {
    expect(file_get_contents(__DIR__.'/doctrine/entities/IdentifierRecord.generated.php'))->toBe(EntityFixtureGenerator::generate());
});
