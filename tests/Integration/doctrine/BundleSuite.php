<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Doctrine\Bundle\DoctrineBundle\DependencyInjection\DoctrineExtension;
use Doctrine\DBAL\Types\StringType;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\Tools\SchemaTool;
use Stdnum\Doctrine\IdentifierTypeRegistry;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Registry\Registry;
use Stdnum\Symfony\DependencyInjection\StdnumExtension;
use Stdnum\Tests\Integration\DoctrineApplication\DecoratedConnectionFactory;
use Stdnum\Tests\Integration\DoctrineApplication\IdentifierRecord;
use Stdnum\Tests\Integration\DoctrineApplication\Kernel;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DependencyInjection\ContainerBuilder;

require_once __DIR__.'/entities/IdentifierRecord.generated.php';
require_once __DIR__.'/Kernel.php';

it('uses the enabled Bundle mapping to persist and restore all56 through a real DoctrineBundle kernel', function (): void {
    $kernel = new Kernel();
    try {
        $kernel->boot();
        $manager = $kernel->getContainer()->get('stdnum.test.em');
        if (Kernel::usesTypeLocator()) {
            $manager->getConnection()->executeQuery('SELECT 1');
            expect(Kernel::taggedType($manager->getConnection()))->toBeInstanceOf(StringType::class);
        }
        $metadata = $manager->getClassMetadata(IdentifierRecord::class);
        (new SchemaTool($manager))->createSchema([$metadata]);
        $record = new IdentifierRecord();
        $ids = [];
        foreach (Registry::all() as $entry) {
            $property = str_replace('.', '_', $entry['id']);
            $record->$property = (new IdentifierCodec($entry['id']))->parse(IdentifierSamples::all()[$entry['class']]['valid']);
            $ids[] = $entry['id'];
        }
        expect($ids)->toHaveCount(count(\Stdnum\Tests\Integration\Fixtures\IdentifierSamples::all()));
        $manager->persist($record);
        $manager->flush();
        $id = $record->id;
        $manager->clear();
        $loaded = $manager->find(IdentifierRecord::class, $id);
        foreach (Registry::all() as $entry) {
            $property = str_replace('.', '_', $entry['id']);
            expect($loaded->$property::class)->toBe($entry['class']);
            expect($loaded->$property->compact())->toBe(IdentifierSamples::all()[$entry['class']]['canonical']);
        }
        expect((new SchemaTool($manager))->getUpdateSchemaSql([$metadata]))->toBe([]);
    } finally {
        $kernel->shutdown();
    }
});

it('preserves unprocessed DoctrineBundle configuration fragments when prepending identifier types', function (): void {
    $container = new ContainerBuilder();
    $extension = new StdnumExtension();
    $container->registerExtension($extension);
    $container->registerExtension(new DoctrineExtension());
    $container->loadFromExtension('stdnum', ['doctrine' => ['enabled' => true]]);
    $container->loadFromExtension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite']]);
    $fragments = $container->getExtensionConfig('doctrine');
    if (method_exists($container, 'setExtensionConfig')) {
        $fragments[] = new stdClass();
        $container->setExtensionConfig('doctrine', $fragments);
    }

    $extension->prepend($container);
    expect($container->getExtensionConfig('doctrine'))->toBe([
        ['dbal' => ['types' => IdentifierTypeRegistry::typeMap()]],
        ...$fragments,
    ]);
});

it('reads a column when DoctrineBundle lists only the generated type the application maps', function (): void {
    // A fresh process, because other tests register every type in the shared registry.
    $source = 'require '.var_export(__DIR__.'/bootstrap.php', true).'; require '.var_export(__DIR__.'/Kernel.php', true).';'.<<<'PHP'
        $kernel = new Stdnum\Tests\Integration\DoctrineApplication\Kernel(singleType: true);
        $kernel->boot();
        $connection = $kernel->getContainer()->get('stdnum.test.connection');
        $connection->executeStatement('CREATE TABLE customers (identifier VARCHAR(128))');
        $connection->insert('customers', ['identifier' => '2700925426704'], ['identifier' => 'stdnum_ro_cnp']);
        $identifier = $connection->convertToPHPValue($connection->fetchOne('SELECT identifier FROM customers'), 'stdnum_ro_cnp');
        try {
            $connection->convertToPHPValue(null, 'stdnum_eu_vat');
            $other = 'registered';
        } catch (Doctrine\DBAL\Exception) {
            $other = 'unknown';
        }
        echo json_encode([$identifier::class, $identifier->value(), $other]);
        PHP;
    expect(json_decode(\Stdnum\Tests\Differential\Arm::runPhp($source), true, flags: JSON_THROW_ON_ERROR))
        ->toBe([\Stdnum\RO\Cnp\Cnp::class, '2700925426704', 'unknown']);
});

it('refuses a foreign global type before Bundle compilation without overriding the instance', function (): void {
    IdentifierTypeRegistry::registerAll();
    $original = Type::getType('stdnum_ro_cnp');
    $foreign = new StringType();
    Type::getTypeRegistry()->override('stdnum_ro_cnp', $foreign);
    $kernel = new Kernel();
    try {
        expect(fn () => $kernel->boot())->toThrow(LogicException::class);
        expect(Type::getType('stdnum_ro_cnp'))->toBe($foreign);
    } finally {
        Type::getTypeRegistry()->override('stdnum_ro_cnp', $original);
        $kernel->shutdown();
    }
});

it('warms the real Bundle cache and interleaves two independently configured entity and connection contexts', function (): void {
    $kernel = new Kernel(multipleContexts: true);
    try {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        expect($application->find('cache:warmup')->run(new ArrayInput([]), $output))->toBe(0);
        expect($output->fetch())->toContain('was successfully warmed');
        $first = $kernel->getContainer()->get('stdnum.test.em');
        $second = $kernel->getContainer()->get('stdnum.test.second_em');
        expect($first)->not->toBe($second);
        expect($first->getConnection())->not->toBe($second->getConnection());
        $contexts = [];
        foreach ([$first, $second] as $index => $manager) {
            (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(IdentifierRecord::class)]);
            $record = new IdentifierRecord();
            $record->id = $index + 11;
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
            expect($loaded->ro_cnp)->toBeInstanceOf(\Stdnum\RO\Cnp\Cnp::class);
            expect($loaded->eu_vat)->toBeInstanceOf(\Stdnum\EU\Vat::class);
            expect($loaded->ro_cnp->compact())->toBe(IdentifierSamples::all()[\Stdnum\RO\Cnp\Cnp::class]['canonical']);
            expect($loaded->eu_vat->compact())->toBe(IdentifierSamples::all()[\Stdnum\EU\Vat::class]['canonical']);
        }
    } finally {
        $kernel->shutdown();
    }
});

it('refuses a foreign global type registered after compilation before first connection initialization', function (): void {
    IdentifierTypeRegistry::registerAll();
    $original = Type::getType('stdnum_ro_cnp');
    $foreign = new StringType();
    $kernel = new Kernel(deferConnections: true);
    try {
        $kernel->boot();
        expect($kernel->getContainer()->initialized('doctrine.dbal.default_connection'))->toBeFalse();
        Type::getTypeRegistry()->override('stdnum_ro_cnp', $foreign);
        expect(fn () => $kernel->getContainer()->get('stdnum.test.connection')->executeQuery('SELECT 1'))->toThrow(LogicException::class);
        expect(Type::getType('stdnum_ro_cnp'))->toBe($foreign);
    } finally {
        Type::getTypeRegistry()->override('stdnum_ro_cnp', $original);
        $kernel->shutdown();
    }
});

it('keeps an application decorator of the connection factory behind the guard', function (): void {
    $kernel = new Kernel(decoratedFactory: true);
    try {
        DecoratedConnectionFactory::$calls = 0;
        $kernel->boot();
        $connection = $kernel->getContainer()->get('stdnum.test.connection');
        $valid = IdentifierSamples::all()[\Stdnum\RO\Cnp\Cnp::class]['valid'];
        expect($connection->executeQuery('SELECT 1')->fetchOne())->toBe(1);
        expect($connection->convertToPHPValue($valid, 'stdnum_ro_cnp'))->toBeInstanceOf(\Stdnum\RO\Cnp\Cnp::class);
        expect(DecoratedConnectionFactory::$calls)->toBe(1);
    } finally {
        $kernel->shutdown();
    }

    $original = Type::getType('stdnum_ro_cnp');
    $kernel = new Kernel(deferConnections: true, decoratedFactory: true);
    try {
        $kernel->boot();
        Type::getTypeRegistry()->override('stdnum_ro_cnp', new StringType());
        DecoratedConnectionFactory::$calls = 0;
        expect(fn () => $kernel->getContainer()->get('stdnum.test.connection')->executeQuery('SELECT 1'))->toThrow(LogicException::class);
        expect(DecoratedConnectionFactory::$calls)->toBe(0);
    } finally {
        Type::getTypeRegistry()->override('stdnum_ro_cnp', $original);
        $kernel->shutdown();
    }
});

it('refuses foreign configured types injected by a later compiler pass before connection initialization', function (): void {
    if (Kernel::usesTypeLocator()) {
        IdentifierTypeRegistry::registerAll();
        $taggedKernel = new Kernel(deferConnections: true, conflictingTag: true);
        $prior = Type::getType('stdnum_ro_cnp');
        try {
            $taggedKernel->boot();
            expect(fn () => $taggedKernel->getContainer()->get('stdnum.test.connection'))
                ->toThrow(LogicException::class, 'The final Doctrine identifier type configuration is incomplete or conflicting.');
            expect(Type::getType('stdnum_ro_cnp'))->toBe($prior);
        } finally {
            $taggedKernel->shutdown();
        }
    }

    IdentifierTypeRegistry::registerAll();
    $original = Type::getType('stdnum_ro_cnp');
    $kernel = new Kernel(lateTypeConfig: true, deferConnections: true);
    try {
        expect(function () use ($kernel): void {
            $kernel->boot();
            $kernel->getContainer()->get('stdnum.test.connection')->executeQuery('SELECT 1');
        })->toThrow(LogicException::class);
        expect(Type::getType('stdnum_ro_cnp'))->toBe($original);
    } finally {
        $kernel->shutdown();
    }
});

it('refuses a connection type provider set after the guard inspected the container', function (): void {
    if (! Kernel::usesTypeLocator() || ! method_exists(\Doctrine\DBAL\Configuration::class, 'setTypeProvider')) {
        // Without connection-local providers every connection uses the global registry checked above.
        expect(method_exists(\Doctrine\DBAL\Configuration::class, 'setTypeProvider') && Kernel::usesTypeLocator())->toBeFalse();

        return;
    }
    $kernel = new Kernel(deferConnections: true, lateTypeProvider: true);
    try {
        $kernel->boot();
        expect($kernel->getContainer()->initialized('doctrine.dbal.default_connection'))->toBeFalse();
        expect(fn () => $kernel->getContainer()->get('stdnum.test.connection'))
            ->toThrow(LogicException::class, 'A Doctrine connection type provider resolves an identifier type to another class.');
    } finally {
        $kernel->shutdown();
    }
    $standard = new Kernel(deferConnections: true);
    try {
        $standard->boot();
        expect($standard->getContainer()->get('stdnum.test.connection')->executeQuery('SELECT 1')->fetchOne())->toBe(1);
    } finally {
        $standard->shutdown();
    }
});

it('resolves a typed identifier through MapEntity and returns a 404 for absent or malformed route values', function (): void {
    $kernel = new Kernel();
    try {
        $kernel->boot();
        $container = $kernel->getContainer();
        $manager = $container->get('stdnum.test.em');
        (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(IdentifierRecord::class)]);
        $record = new IdentifierRecord();
        $record->ro_cnp = \Stdnum\RO\Cnp\Cnp::fake(seed: 1, now: IdentifierSamples::now());
        $manager->persist($record);
        $manager->flush();
        $manager->clear();
        $resolver = new \Symfony\Bridge\Doctrine\ArgumentResolver\EntityValueResolver($container->get('doctrine'));
        $argument = new \Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata(
            'record',
            IdentifierRecord::class,
            false,
            false,
            null,
            attributes: [new \Symfony\Bridge\Doctrine\Attribute\MapEntity(mapping: ['number' => 'ro_cnp'])],
        );
        $lookup = static fn (string $number) => $resolver->resolve(new \Symfony\Component\HttpFoundation\Request(attributes: ['number' => $number]), $argument);
        expect($lookup($record->ro_cnp->compact())[0]->id)->toBe($record->id);
        $absent = \Stdnum\RO\Cnp\Cnp::fake(seed: 2, now: IdentifierSamples::now())->compact();
        expect($absent)->not->toBe($record->ro_cnp->compact());
        foreach ([$absent, '?'] as $value) {
            expect(fn () => $lookup($value))->toThrow(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        }
    } finally {
        $kernel->shutdown();
    }
});
