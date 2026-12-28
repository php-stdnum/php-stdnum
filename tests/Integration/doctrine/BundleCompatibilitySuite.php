<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration\DoctrineApplication;

use Composer\InstalledVersions;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\StringType;
use Doctrine\DBAL\Types\Type;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\MigrationPlan;
use Doctrine\Migrations\Metadata\MigrationPlanList;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\Version;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Stdnum\Doctrine\IdentifierConversionException;
use Stdnum\Doctrine\IdentifierTypeRegistry;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Registry\Registry;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;
use Stdnum\Tests\RO\Cnp\TestVectors;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

require_once __DIR__.'/entities/IdentifierRecord.generated.php';
require_once __DIR__.'/Kernel.php';

/** A PHPUnit/ParaTest host for graphs that cannot install Pest's Console dependency. */
final class BundleCompatibilitySuite extends TestCase
{
    public function testAllRegisteredTypesPersistHydrateBindAndMigrateInTheRealBundle(): void
    {
        $kernel = new Kernel();
        try {
            $kernel->boot();
            $manager = $kernel->getContainer()->get('stdnum.test.em');
            $connection = $manager->getConnection();
            if (Kernel::usesTypeLocator()) {
                $manager->getConnection()->executeQuery('SELECT 1');
                self::assertInstanceOf(StringType::class, Kernel::taggedType($manager->getConnection()));
            }
            $metadata = $manager->getClassMetadata(IdentifierRecord::class);
            self::assertCount(count(IdentifierSamples::all()) + 1, $metadata->fieldMappings);
            $registryClasses = array_column(Registry::all(), 'class');
            self::assertCount(count(IdentifierSamples::all()), $registryClasses);
            self::assertSame($registryClasses, array_keys(IdentifierSamples::all()));
            self::assertCount(count(IdentifierSamples::all()), IdentifierTypeRegistry::typeMap());
            $tool = new SchemaTool($manager);
            $tool->createSchema([$metadata]);
            self::assertSame([], $tool->getUpdateSchemaSql([$metadata]));
            $record = new IdentifierRecord();
            $empty = new IdentifierRecord();
            foreach (Registry::all() as $entry) {
                $property = str_replace('.', '_', $entry['id']);
                $record->$property = (new IdentifierCodec($entry['id']))->parse(IdentifierSamples::all()[$entry['class']]['normalized']);
            }
            $manager->persist($record);
            $manager->persist($empty);
            $manager->flush();
            $id = $record->id;
            $emptyId = $empty->id;
            $manager->clear();
            $loaded = $manager->find(IdentifierRecord::class, $id);
            $nullable = $manager->find(IdentifierRecord::class, $emptyId);
            $raw = $connection->fetchAssociative('SELECT * FROM identifier_records WHERE id = ?', [$id]);
            foreach (Registry::all() as $entry) {
                $property = str_replace('.', '_', $entry['id']);
                $sample = IdentifierSamples::all()[$entry['class']];
                $type = 'stdnum_'.$property;
                self::assertSame($entry['class'], $loaded->$property::class);
                self::assertSame($sample['canonical'], $loaded->$property->compact());
                self::assertSame($sample['canonical'], $raw[$property]);
                self::assertNull($nullable->$property);
                self::assertSame($sample['canonical'], $connection->executeQuery('SELECT ?', [$loaded->$property], [$type])->fetchOne());
                self::assertNull($connection->convertToPHPValue(null, $type));
                try {
                    $connection->convertToPHPValue($sample['invalid'], $type);
                    self::fail('Invalid stored identifier was accepted.');
                } catch (IdentifierConversionException $exception) {
                    self::assertSame($entry['id'], $exception->type);
                    self::assertSame('from_database', $exception->direction);
                    self::assertNull($exception->getPrevious());
                    self::assertStringNotContainsString($sample['invalid'], $exception->getMessage());
                }
            }
            foreach (['00000013', '000000019'] as $rawTfn) {
                $loaded->au_tfn = \Stdnum\AU\Tfn::parse($rawTfn);
                $manager->flush();
                $manager->clear();
                $loaded = $manager->find(IdentifierRecord::class, $id);
                self::assertInstanceOf(\Stdnum\AU\Tfn::class, $loaded->au_tfn);
                self::assertSame($rawTfn, $loaded->au_tfn->compact());
                self::assertSame($rawTfn, $connection->fetchOne('SELECT au_tfn FROM identifier_records WHERE id = ?', [$id]));
            }
            $query = $manager->createQuery('SELECT r FROM '.IdentifierRecord::class.' r WHERE r.ro_cnp = :identifier');
            $query->setParameter('identifier', $loaded->ro_cnp, 'stdnum_ro_cnp');
            self::assertSame($loaded, $query->getSingleResult());
            $old = $loaded->ro_cnp;
            $loaded->ro_cnp = \Stdnum\RO\Cnp\Cnp::parse($old->compact());
            self::assertNotSame($old, $loaded->ro_cnp);
            $manager->getUnitOfWork()->computeChangeSets();
            $changes = $manager->getUnitOfWork()->getEntityChangeSet($loaded);
            if (version_compare(InstalledVersions::getVersion('doctrine/orm') ?? '', '3.8.0', '>=')) {
                self::assertSame([], $changes);
            } else {
                self::assertArrayHasKey('ro_cnp', $changes);
            }
            $manager->flush();
            $manager->clear();
            $loaded = $manager->find(IdentifierRecord::class, $id);
            self::assertSame($old->compact(), $loaded->ro_cnp->compact());
            $replacement = TestVectors::VALID_CNPS['S=2 F 1990 Iasi 22'];
            self::assertNotSame($old->compact(), $replacement);
            $loaded->ro_cnp = \Stdnum\RO\Cnp\Cnp::parse($replacement);
            $manager->getUnitOfWork()->computeChangeSets();
            self::assertArrayHasKey('ro_cnp', $manager->getUnitOfWork()->getEntityChangeSet($loaded));
            $manager->flush();
            $manager->clear();
            self::assertSame($replacement, $manager->find(IdentifierRecord::class, $id)->ro_cnp->compact());
            $schemaManager = $connection->createSchemaManager();
            $schema = $schemaManager->introspectSchema();
            self::assertCount(count(IdentifierSamples::all()) + 1, $schema->getTable('identifier_records')->getColumns());
            $target = clone $schema;
            $target->getTable('identifier_records')->addColumn('application_note', 'string', ['length' => 32, 'notnull' => false]);
            $factory = DependencyFactory::fromConnection(new ConfigurationArray([]), new ExistingConnection($connection));
            $factory->getMetadataStorage()->ensureInitialized();
            $migration = new class ($connection, new NullLogger()) extends AbstractMigration {
                public function up(Schema $schema): void
                {
                    $schema->getTable('identifier_records')->addColumn('application_note', 'string', ['length' => 32, 'notnull' => false]);
                }
            };
            $plan = new MigrationPlan(new Version('BundleCompatibilityNote'), $migration, Direction::UP);
            self::assertCount(1, $factory->getMigrator()->migrate(new MigrationPlanList([$plan], Direction::UP), new MigratorConfiguration()));
            self::assertFalse($plan->getResult()->hasError());
            self::assertTrue($plan->getResult()->hasSql());
            $after = $schemaManager->introspectSchema();
            $after->dropTable('doctrine_migration_versions');
            $platform = $connection->getDatabasePlatform();
            self::assertSame([], $platform->getAlterSchemaSQL($schemaManager->createComparator()->compareSchemas($after, $target)));
        } finally {
            $kernel->shutdown();
        }
    }

    public function testRealCacheWarmupAndMultipleConnectionContexts(): void
    {
        $kernel = new Kernel(multipleContexts: true);
        try {
            $application = new Application($kernel);
            $output = new BufferedOutput();
            self::assertSame(0, $application->find('cache:warmup')->run(new ArrayInput([]), $output));
            self::assertStringContainsString('was successfully warmed', $output->fetch());
            $first = $kernel->getContainer()->get('stdnum.test.em');
            $second = $kernel->getContainer()->get('stdnum.test.second_em');
            self::assertNotSame($first, $second);
            self::assertNotSame($first->getConnection(), $second->getConnection());
            $contexts = [];
            foreach ([$first, $second] as $manager) {
                (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(IdentifierRecord::class)]);
                $record = new IdentifierRecord();
                $record->ro_cnp = \Stdnum\RO\Cnp\Cnp::parse(IdentifierSamples::all()[\Stdnum\RO\Cnp\Cnp::class]['valid']);
                $record->eu_vat = \Stdnum\EU\Vat::parse(IdentifierSamples::all()[\Stdnum\EU\Vat::class]['valid']);
                $manager->persist($record);
                $contexts[] = [$manager, $record];
            }
            foreach (array_reverse($contexts) as [$manager, $record]) {
                $manager->flush();
                $id = $record->id;
                $manager->clear();
                $loaded = $manager->find(IdentifierRecord::class, $id);
                self::assertInstanceOf(\Stdnum\RO\Cnp\Cnp::class, $loaded->ro_cnp);
                self::assertInstanceOf(\Stdnum\EU\Vat::class, $loaded->eu_vat);
            }
        } finally {
            $kernel->shutdown();
        }
    }

    public function testAnApplicationDecoratorOfTheConnectionFactoryIsKept(): void
    {
        $kernel = new Kernel(decoratedFactory: true);
        try {
            DecoratedConnectionFactory::$calls = 0;
            $kernel->boot();
            $connection = $kernel->getContainer()->get('stdnum.test.connection');
            $valid = IdentifierSamples::all()[\Stdnum\RO\Cnp\Cnp::class]['valid'];
            self::assertInstanceOf(\Stdnum\RO\Cnp\Cnp::class, $connection->convertToPHPValue($valid, 'stdnum_ro_cnp'));
            self::assertSame(1, $connection->executeQuery('SELECT 1')->fetchOne());
            self::assertSame(1, DecoratedConnectionFactory::$calls);
        } finally {
            $kernel->shutdown();
        }
    }

    public function testForeignGlobalTypesAreNotOverwrittenBeforeCompilation(): void
    {
        $this->assertForeignTypeIsRetained(false);
    }

    public function testForeignGlobalTypesAreNotOverwrittenAfterCompilation(): void
    {
        $this->assertForeignTypeIsRetained(true);
    }

    private function assertForeignTypeIsRetained(bool $late): void
    {
        IdentifierTypeRegistry::registerAll();
        $original = Type::getType('stdnum_ro_cnp');
        $foreign = new StringType();
        $kernel = new Kernel(deferConnections: $late);
        try {
            if ($late) {
                $kernel->boot();
                self::assertFalse($kernel->getContainer()->initialized('doctrine.dbal.default_connection'));
            }
            Type::getTypeRegistry()->override('stdnum_ro_cnp', $foreign);
            try {
                if ($late) {
                    $kernel->getContainer()->get('stdnum.test.connection')->executeQuery('SELECT 1');
                } else {
                    $kernel->boot();
                }
                self::fail('Conflicting application type was accepted.');
            } catch (LogicException) {
                self::assertSame($foreign, Type::getType('stdnum_ro_cnp'));
            }
        } finally {
            Type::getTypeRegistry()->override('stdnum_ro_cnp', $original);
            $kernel->shutdown();
        }
    }

    public function testLateCompilerConfigurationCannotReplaceTheMapping(): void
    {
        if (Kernel::usesTypeLocator()) {
            IdentifierTypeRegistry::registerAll();
            $taggedKernel = new Kernel(deferConnections: true, conflictingTag: true);
            $prior = Type::getType('stdnum_ro_cnp');
            try {
                $taggedKernel->boot();
                try {
                    $taggedKernel->getContainer()->get('stdnum.test.connection');
                    self::fail('A tagged service replaced an identifier type.');
                } catch (LogicException $error) {
                    self::assertSame('The final Doctrine identifier type configuration is incomplete or conflicting.', $error->getMessage());
                }
                self::assertSame($prior, Type::getType('stdnum_ro_cnp'));
            } finally {
                $taggedKernel->shutdown();
            }
        }

        IdentifierTypeRegistry::registerAll();
        $original = Type::getType('stdnum_ro_cnp');
        $kernel = new Kernel(lateTypeConfig: true, deferConnections: true);
        try {
            try {
                $kernel->boot();
                $kernel->getContainer()->get('stdnum.test.connection')->executeQuery('SELECT 1');
                self::fail('Late conflicting configuration was accepted.');
            } catch (LogicException) {
                self::assertSame($original, Type::getType('stdnum_ro_cnp'));
            }
        } finally {
            $kernel->shutdown();
        }
    }
}
