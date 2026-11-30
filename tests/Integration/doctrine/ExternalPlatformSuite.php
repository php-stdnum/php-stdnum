<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Stdnum\Doctrine\IdentifierTypeRegistry;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Registry\Registry;
use Stdnum\Tests\Integration\DoctrineApplication\IdentifierRecord;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;

require_once __DIR__.'/entities/IdentifierRecord.generated.php';

/** Configuration is supplied only by the explicit disposable-database lane. */
function externalConnection(): \Doctrine\DBAL\Connection
{
    $file = getenv('STDNUM_DOCTRINE_DATABASE_CONFIG');
    if (! is_string($file) || ! is_file($file)) {
        throw new LogicException('The external database lane requires its explicit connection configuration.');
    }
    $parameters = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    if (! is_array($parameters) || ! in_array($parameters['driver'] ?? null, ['pdo_pgsql', 'pdo_mysql'], true)) {
        throw new LogicException('The external database lane requires a PostgreSQL or MySQL PDO connection.');
    }

    return DriverManager::getConnection($parameters);
}

/** Keep each utf8mb4 row below the InnoDB inline row limit, including nullable columns. */
function externalIdentifierBatches(): array
{
    $entries = Registry::all();
    expect(array_column($entries, 'id'))->toHaveCount(count(IdentifierSamples::all()))
        ->and(array_unique(array_column($entries, 'id')))->toHaveCount(count(IdentifierSamples::all()));

    return array_chunk($entries, 12);
}

function verifyExternalDbalBatch(array $entries): array
{
    $connection = externalConnection();
    $tableName = 'stdnum_external_'.bin2hex(random_bytes(5));
    $schema = new Schema();
    $table = $schema->createTable($tableName);
    $table->addColumn('id', 'integer');
    $table->setPrimaryKey(['id']);
    $types = [];
    $values = ['id' => 1];
    $expected = ['id' => 1];
    $classes = [];
    foreach ($entries as $entry) {
        $column = str_replace('.', '_', $entry['id']);
        $types[$column] = 'stdnum_'.$column;
        $table->addColumn($column, $types[$column], ['length' => 128, 'notnull' => false]);

        $values[$column] = (new IdentifierCodec($entry['id']))->parse(IdentifierSamples::all()[$entry['class']]['normalized']);
        $expected[$column] = IdentifierSamples::all()[$entry['class']]['canonical'];
        $classes[$column] = $entry['class'];
    }
    $platform = $connection->getDatabasePlatform();
    try {
        foreach ($schema->toSql($platform) as $sql) {
            $connection->executeStatement($sql);
        }
        $connection->insert($tableName, $values, $types);
        $connection->insert($tableName, ['id' => 2]);
        $other = externalConnection();
        try {
            $raw = $other->fetchAssociative('SELECT * FROM '.$tableName.' WHERE id = 1');
            $nullable = $other->fetchAssociative('SELECT * FROM '.$tableName.' WHERE id = 2');
            foreach ($classes as $column => $class) {
                expect($raw[$column])->toBe($expected[$column]);
                $hydrated = $other->convertToPHPValue($raw[$column], $types[$column]);
                expect($hydrated::class)->toBe($class)->and($hydrated->compact())->toBe($expected[$column]);
                expect($nullable[$column])->toBeNull();
                expect($other->executeQuery('SELECT '.$column.' FROM '.$tableName.' WHERE '.$column.' = ?', [$values[$column]], [$types[$column]])->fetchOne())->toBe($expected[$column]);
            }
        } finally {
            $other->close();
        }
        $manager = $connection->createSchemaManager();
        $actual = $manager->introspectTable($tableName);
        $comparator = $manager->createComparator();
        $diff = $comparator->compareTables($actual, $table);
        expect($platform->getAlterTableSQL($diff))->toBe([]);
        foreach ($classes as $column => $class) {
            $storedColumn = $actual->getColumn($column);
            expect($storedColumn->getLength())->toBe(128);
            $expectedType = method_exists(Type::class, 'requiresSQLCommentHint') ? $types[$column] : 'string';
            expect(Type::getTypeRegistry()->lookupName($storedColumn->getType()))->toBe($expectedType);
        }
        $target = clone $table;
        $target->addColumn('application_note', 'string', ['length' => 32, 'notnull' => false]);
        $migration = $platform->getAlterTableSQL($comparator->compareTables($actual, $target));
        expect($migration)->not->toBe([]);
        foreach ($migration as $sql) {
            $connection->executeStatement($sql);
        }
        expect($platform->getAlterTableSQL($comparator->compareTables($manager->introspectTable($tableName), $target)))->toBe([]);
    } finally {
        $connection->executeStatement('DROP TABLE IF EXISTS '.$tableName);
        $connection->close();
    }
    return array_values($classes);
}

it('persists every identifier on the external database and compares its migrated character schema', function (): void {
    IdentifierTypeRegistry::registerAll();
    $observed = [];
    foreach (externalIdentifierBatches() as $entries) {
        array_push($observed, ...verifyExternalDbalBatch($entries));
    }
    expect($observed)->toBe(array_column(Registry::all(), 'class'));
});

function verifyExternalOrmBatch(array $entries): array
{
    $connection = externalConnection();
    $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/entities'], true);
    if (PHP_VERSION_ID >= 80400) {
        $configuration->enableNativeLazyObjects(true);
    }
    $manager = new EntityManager($connection, $configuration);
    $metadata = clone $manager->getClassMetadata(IdentifierRecord::class);
    $fields = ['id' => true];
    foreach ($entries as $entry) {
        $fields[str_replace('.', '_', $entry['id'])] = true;
    }
    // Preserve the generated property's attribute mapping and declared PHP type.
    // Each physical table maps the ID plus one disjoint slice of those properties.
    $metadata->fieldMappings = array_intersect_key($metadata->fieldMappings, $fields);
    $metadata->fieldNames = array_intersect_key($metadata->fieldNames, $fields);
    $metadata->columnNames = array_intersect_key($metadata->columnNames, $fields);
    $metadata->propertyAccessors = array_intersect_key($metadata->propertyAccessors, $fields);
    expect(array_keys($metadata->fieldMappings))->toBe(array_keys($fields));
    $manager->getMetadataFactory()->setMetadataFor(IdentifierRecord::class, $metadata);
    $tool = new SchemaTool($manager);
    try {
        $tool->createSchema([$metadata]);
        $record = new IdentifierRecord();
        foreach ($entries as $entry) {
            $property = str_replace('.', '_', $entry['id']);
            $record->$property = (new IdentifierCodec($entry['id']))->parse(IdentifierSamples::all()[$entry['class']]['valid']);
        }
        $empty = new IdentifierRecord();
        $empty->id = 2;
        $manager->persist($record);
        $manager->persist($empty);
        $manager->flush();
        $manager->clear();
        $loaded = $manager->find(IdentifierRecord::class, 1);
        $nullable = $manager->find(IdentifierRecord::class, 2);
        $population = [];
        foreach ($entries as $entry) {
            $property = str_replace('.', '_', $entry['id']);
            expect($loaded->$property::class)->toBe($entry['class']);
            expect($loaded->$property->compact())->toBe(IdentifierSamples::all()[$entry['class']]['canonical']);
            expect($nullable->$property)->toBeNull();
            $population[] = $entry['class'];
        }
        if (isset($fields['ro_cnp'])) {
            $query = $manager->createQuery('SELECT r FROM '.IdentifierRecord::class.' r WHERE r.ro_cnp = :identifier');
            $query->setParameter('identifier', $loaded->ro_cnp, 'stdnum_ro_cnp');
            expect($query->getSingleResult())->toBe($loaded);
        }
        expect($tool->getUpdateSchemaSql([$metadata]))->toBe([]);
    } finally {
        $tool->dropSchema([$metadata]);
        $manager->close();
        $connection->close();
    }
    return $population;
}

it('restores all exact ORM properties through the external database and explicit query parameters', function (): void {
    IdentifierTypeRegistry::registerAll();
    $observed = [];
    foreach (externalIdentifierBatches() as $entries) {
        array_push($observed, ...verifyExternalOrmBatch($entries));
    }
    expect($observed)->toBe(array_column(Registry::all(), 'class'));
});
