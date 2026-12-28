<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\StringType;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\TypeRegistry;
use Stdnum\Doctrine\IdentifierConversionException;
use Stdnum\Doctrine\IdentifierTypeRegistry;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\ReasonCode;
use Stdnum\Registry\Registry;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;

// DBAL 3 has a final type constructor and only accepts eager instances.
if (is_subclass_of(TypeRegistry::class, Traversable::class)) {
    final class DoctrineLazyFailureStringType extends StringType
    {
        private string $canary = 'private-lazy-doctrine-constructor-614093';

        public function __construct()
        {
            throw new RuntimeException($this->canary);
        }
    }
}

$doctrineRows = [];
foreach (IdentifierSamples::all() as $doctrineClass => $doctrineSample) {
    $doctrineRows[$doctrineClass] = [$doctrineClass, $doctrineSample];
}

/** @return array<string, Type> */
function doctrineRegisteredTypeInstances(TypeRegistry $registry): array
{
    if (method_exists($registry, 'getMap')) {
        return $registry->getMap();
    }

    return iterator_to_array($registry);
}

it('preserves registry instances and conflict atomicity across supported DBAL versions', function (): void {
    $registry = new TypeRegistry();
    $before = doctrineRegisteredTypeInstances($registry);
    $unexpected = null;
    try {
        IdentifierTypeRegistry::assertCompatible($registry);
    } catch (Throwable $error) {
        $unexpected = $error::class;
    }
    expect($unexpected)->toBeNull()
        ->and(doctrineRegisteredTypeInstances($registry))->toBe($before);

    try {
        IdentifierTypeRegistry::registerAll($registry);
    } catch (Throwable $error) {
        $unexpected = $error::class;
    }
    expect($unexpected)->toBeNull();
    $first = doctrineRegisteredTypeInstances($registry);
    expect($first)->toHaveCount(count($before) + count(IdentifierSamples::all()));
    foreach ($before as $name => $instance) {
        expect($first[$name])->toBe($instance);
    }
    foreach (IdentifierTypeRegistry::typeMap() as $name => $class) {
        expect($first[$name]::class)->toBe($class);
    }
    try {
        IdentifierTypeRegistry::registerAll($registry);
        IdentifierTypeRegistry::assertCompatible($registry);
    } catch (Throwable $error) {
        $unexpected = $error::class;
    }
    expect($unexpected)->toBeNull()
        ->and(doctrineRegisteredTypeInstances($registry))->toBe($first);

    $foreign = new StringType();
    $generated = new \Stdnum\Doctrine\Types\Generated\RoCnpType();
    foreach ([
        new TypeRegistry(['stdnum_ro_cnp' => $foreign]),
        new TypeRegistry(['foreign_identifier' => $generated]),
    ] as $conflict) {
        $original = doctrineRegisteredTypeInstances($conflict);
        foreach (['assertCompatible', 'registerAll'] as $operation) {
            $unexpected = null;
            $rejected = false;
            try {
                IdentifierTypeRegistry::$operation($conflict);
            } catch (LogicException) {
                $rejected = true;
            } catch (Throwable $error) {
                $unexpected = $error::class;
            }
            expect($unexpected)->toBeNull()->and($rejected)->toBeTrue()
                ->and(doctrineRegisteredTypeInstances($conflict))->toBe($original);
        }
    }
});

it('detects an alias alongside the correct mapping in either registration order', function (bool $aliasFirst): void {
    $class = \Stdnum\Doctrine\Types\Generated\RoCnpType::class;
    $registry = new TypeRegistry();
    $first = $aliasFirst ? 'application_cnp' : 'stdnum_ro_cnp';
    $second = $aliasFirst ? 'stdnum_ro_cnp' : 'application_cnp';
    $registry->register($first, new $class());
    if (! $aliasFirst) {
        IdentifierTypeRegistry::assertCompatible($registry);
    }
    $registry->register($second, new $class());
    $before = doctrineRegisteredTypeInstances($registry);
    expect(fn () => IdentifierTypeRegistry::registerAll($registry))->toThrow(LogicException::class, 'A Doctrine identifier type class is already registered under another name.')
        ->and(doctrineRegisteredTypeInstances($registry))->toBe($before);
})->with([true, false]);

it('uses the default DBAL provider without deprecated external registry calls', function (): void {
    $source = <<<'PHP'
        require (getenv('STDNUM_DOCTRINE_ENV') ?: getcwd()).'/vendor/autoload.php';
        use Doctrine\DBAL\Types\Type;
        use Doctrine\Deprecations\Deprecation;
        use Stdnum\Doctrine\IdentifierTypeRegistry;
        Deprecation::enableTrackingDeprecations();
        IdentifierTypeRegistry::assertCompatible();
        IdentifierTypeRegistry::registerAll();
        $packageCount = Deprecation::getUniqueTriggeredDeprecationsCount();
        $registry = Type::getTypeRegistry();
        $controlCount = Deprecation::getUniqueTriggeredDeprecationsCount() - $packageCount;
        echo json_encode([$packageCount, $controlCount, $registry->has('stdnum_ro_cnp')]);
        PHP;
    $observed = json_decode(\Stdnum\Tests\Differential\Arm::runPhp($source), true, flags: JSON_THROW_ON_ERROR);
    expect($observed)->toBe([0, (int) method_exists(\Doctrine\DBAL\Configuration::class, 'getTypeProvider'), true]);
});

it('stores and reads a column when the application registers only the generated type it maps', function (): void {
    // A fresh process, because other tests register every type in the shared registry.
    $source = <<<'PHP'
        require (getenv('STDNUM_DOCTRINE_ENV') ?: getcwd()).'/vendor/autoload.php';
        use Doctrine\DBAL\Configuration;
        use Doctrine\DBAL\DriverManager;
        use Doctrine\DBAL\Types\Type;
        use Doctrine\DBAL\Types\TypeRegistry;
        use Stdnum\Doctrine\Types\Generated\RoCnpType;
        $configurations = [];
        if (method_exists(Configuration::class, 'setTypeProvider')) {
            $configurations['own provider'] = (new Configuration())->setTypeProvider(new TypeRegistry([RoCnpType::TYPE_NAME => RoCnpType::class]));
        }
        $configurations['shared registry'] = new Configuration();
        $observed = [];
        foreach ($configurations as $label => $configuration) {
            if ($label === 'shared registry') {
                Type::addType(RoCnpType::TYPE_NAME, RoCnpType::class);
            }
            $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration);
            $connection->executeStatement('CREATE TABLE customers (identifier VARCHAR(128))');
            $connection->insert('customers', ['identifier' => '2700925426704'], ['identifier' => RoCnpType::TYPE_NAME]);
            $identifier = $connection->convertToPHPValue($connection->fetchOne('SELECT identifier FROM customers'), RoCnpType::TYPE_NAME);
            $observed[$label] = [$identifier::class, $identifier->value()];
        }
        echo json_encode([$observed, Type::hasType('stdnum_eu_vat')]);
        PHP;
    $observed = json_decode(\Stdnum\Tests\Differential\Arm::runPhp($source), true, flags: JSON_THROW_ON_ERROR);
    $read = [\Stdnum\RO\Cnp\Cnp::class, '2700925426704'];
    $providers = method_exists(\Doctrine\DBAL\Configuration::class, 'setTypeProvider') ? ['own provider' => $read] : [];
    expect($observed)->toBe([[...$providers, 'shared registry' => $read], false]);
});

it('redacts lazy registry materialization failures without retaining native exceptions or foreign state', function (): void {
    $capability = new TypeRegistry();
    if (! is_iterable($capability)) {
        expect(method_exists($capability, 'getMap'))->toBeTrue()
            ->and(doctrineRegisteredTypeInstances($capability))->toBe([]);

        return;
    }

    $privateCanary = (new ReflectionClass(DoctrineLazyFailureStringType::class))->getDefaultProperties()['canary'];
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $observations = [];
    try {
        foreach (['assertCompatible', 'registerAll'] as $operation) {
            $foreign = new class () extends StringType {
                public string $canary = 'private-foreign-doctrine-state-219705';
            };
            $registry = new TypeRegistry(['application_private_type' => $foreign]);
            $registry->register('application_lazy_failure_type', DoctrineLazyFailureStringType::class);
            $observation = ['caught' => false, 'unexpected' => null, 'previous' => null,
                'leaks' => [], 'protected_frames' => 0, 'unprotected_frames' => []];
            try {
                IdentifierTypeRegistry::$operation($registry);
            } catch (Throwable $error) {
                $observation['caught'] = true;
                $observation['unexpected'] = $error instanceof LogicException ? null : $error::class;
                $observation['previous'] = $error->getPrevious() !== null;
                $trace = $error->getTrace();
                ob_start();
                var_dump($error);
                $debug = ob_get_clean();
                $surfaces = [
                    'message' => $error->getMessage(), 'string' => (string) $error,
                    'trace' => $error->getTraceAsString(), 'debug' => $debug,
                    'print' => print_r($error, true), 'export' => var_export($error, true),
                    'json' => json_encode($error, JSON_THROW_ON_ERROR),
                    'trace_print' => print_r($trace, true), 'trace_export' => var_export($trace, true),
                ];
                foreach ($surfaces as $surface => $rendered) {
                    foreach ([$privateCanary, $foreign->canary] as $canary) {
                        if (str_contains($rendered, $canary)) {
                            $observation['leaks'][] = $surface;
                        }
                    }
                }
                foreach ($trace as $frame) {
                    if (($frame['class'] ?? '') !== IdentifierTypeRegistry::class) {
                        continue;
                    }
                    if (($frame['args'][0] ?? null) instanceof SensitiveParameterValue) {
                        $observation['protected_frames']++;
                    } else {
                        $observation['unprotected_frames'][] = $frame['function'];
                    }
                }
            }
            $observations[$operation] = $observation;
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
    expect(array_keys($observations))->toBe(['assertCompatible', 'registerAll']);
    foreach ($observations as $observation) {
        expect($observation['unexpected'])->toBeNull()->and($observation['caught'])->toBeTrue()
            ->and($observation['previous'])->toBeFalse()->and($observation['leaks'])->toBe([])
            ->and($observation['protected_frames'])->toBeGreaterThan(0)
            ->and($observation['unprotected_frames'])->toBe([]);
    }
});

it('uses the mapped column length when generating a string declaration', function (): void {
    $platform = new \Doctrine\DBAL\Platforms\PostgreSQLPlatform();
    $type = new \Stdnum\Doctrine\Types\Generated\RoCnpType();
    expect($type->getSQLDeclaration([], $platform))->toBe('VARCHAR(128)')
        ->and($type->getSQLDeclaration(['length' => 24], $platform))->toBe('VARCHAR(24)');
});

it('refuses the blanks that a database adds to a wider CHAR column', function (): void {
    $type = new \Stdnum\Doctrine\Types\Generated\FrPassportType();
    $platform = new \Doctrine\DBAL\Platforms\PostgreSQLPlatform();
    $stored = IdentifierSamples::all()[$type::IDENTIFIER_CLASS]['canonical'];

    expect($type->convertToPHPValue($stored, $platform)?->compact())->toBe($stored)
        ->and(fn () => $type->convertToPHPValue($stored.'   ', $platform))
        ->toThrow(IdentifierConversionException::class);
});

it('converts every registered identifier with one stateless generated Doctrine type', function (string $class, array $sample): void {
    $registry = new TypeRegistry();
    IdentifierTypeRegistry::registerAll($registry);
    $id = Registry::idFor($class);
    $name = 'stdnum_'.str_replace('.', '_', $id);
    // Application hosts run this file against the installed package, which ships the
    // generated type map but not its generator (see DoctrineGeneratorTest).
    $typeMap = IdentifierTypeRegistry::typeMap();
    expect($typeMap)->toHaveKey($name);
    $typeClass = $typeMap[$name];
    $type = $registry->get($typeClass::TYPE_NAME);
    $platform = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])->getDatabasePlatform();
    expect($type::class)->toBe($typeClass);
    expect($type::IDENTIFIER_CLASS)->toBe($class);
    expect($type->getName())->toBe($typeClass::TYPE_NAME);
    expect($type->getSQLDeclaration([], $platform))->toBe('VARCHAR(128)');
    expect($type->getBindingType())->toBe(ParameterType::STRING);
    expect($type->convertToPHPValue(null, $platform))->toBeNull();
    expect($type->convertToDatabaseValue(null, $platform))->toBeNull();
    foreach (['valid', 'normalized'] as $input) {
        $object = $type->convertToPHPValue($sample[$input], $platform);
        expect($object::class)->toBe($class);
        expect($object->compact())->toBe($sample['canonical']);
        expect($type->convertToDatabaseValue($sample[$input], $platform))->toBe($sample['canonical']);
        expect($type->convertToDatabaseValue($object, $platform))->toBe($sample['canonical']);
    }
    $wrong = $class === \Stdnum\CZ\Rc::class ? \Stdnum\SK\Rc::parse('7103194175') : \Stdnum\CZ\Rc::parse('7103194175');
    foreach ([$sample['invalid'], '', 17, 1.5, false, [], new stdClass(), $wrong] as $input) {
        foreach (['convertToPHPValue' => 'from_database', 'convertToDatabaseValue' => 'to_database'] as $operation => $direction) {
            try {
                $type->$operation($input, $platform);
                test()->fail('Invalid conversion unexpectedly succeeded.');
            } catch (IdentifierConversionException $exception) {
                expect($exception->type)->toBe($id);
                expect($exception->direction)->toBe($direction);
                $expectedReason = is_string($input)
                    ? ReasonCode::for($class::check($input))
                    : ($direction === 'to_database' && $input === $wrong ? 'wrong_identifier_type' : 'invalid_type');
                expect($exception->reason)->toBe($expectedReason);
                expect($exception->getPrevious())->toBeNull();
                expect($exception->getMessage())->not->toContain($sample['invalid']);
                expect(get_object_vars($exception))->toHaveKeys(['type', 'direction', 'reason']);
            }
        }
    }
    // Database results are strings; a prebuilt object is not a stored SQL scalar.
    expect(fn () => $type->convertToPHPValue((new IdentifierCodec($class))->parse($sample['valid']), $platform))->toThrow(IdentifierConversionException::class);
    expect((new ReflectionObject($type))->getProperties())->toBe([]);
})->with($doctrineRows);

it('registers all types idempotently and preflights name and class conflicts without partial registration', function (): void {
    $registry = new TypeRegistry();
    $before = doctrineRegisteredTypeInstances($registry);
    IdentifierTypeRegistry::registerAll($registry);
    $first = doctrineRegisteredTypeInstances($registry);
    expect($first)->toHaveCount(count($before) + count(IdentifierSamples::all()));
    foreach ($before as $name => $instance) {
        expect($first[$name])->toBe($instance);
    }
    IdentifierTypeRegistry::registerAll($registry);
    expect(doctrineRegisteredTypeInstances($registry))->toBe($first);
    $foreign = new StringType();
    $nameConflict = new TypeRegistry(['stdnum_ro_cnp' => $foreign]);
    $beforeNameConflict = doctrineRegisteredTypeInstances($nameConflict);
    expect($beforeNameConflict['stdnum_ro_cnp'])->toBe($foreign);
    expect(fn () => IdentifierTypeRegistry::registerAll($nameConflict))->toThrow(LogicException::class);
    expect(doctrineRegisteredTypeInstances($nameConflict))->toBe($beforeNameConflict);
    $generated = new \Stdnum\Doctrine\Types\Generated\RoCnpType();
    $classConflict = new TypeRegistry(['foreign_identifier' => $generated]);
    $beforeClassConflict = doctrineRegisteredTypeInstances($classConflict);
    expect($beforeClassConflict['foreign_identifier'])->toBe($generated);
    expect(fn () => IdentifierTypeRegistry::registerAll($classConflict))->toThrow(LogicException::class);
    expect(doctrineRegisteredTypeInstances($classConflict))->toBe($beforeClassConflict);
    IdentifierTypeRegistry::registerAll();
    expect(Type::getType('stdnum_ro_cnp'))->toBeInstanceOf(\Stdnum\Doctrine\Types\Generated\RoCnpType::class);
});

it('redacts every input-bearing Doctrine callback argument and never chains native errors', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    try {
        $type = new \Stdnum\Doctrine\Types\Generated\RoCnpType();
        foreach (['convertToPHPValue', 'convertToDatabaseValue'] as $operation) {
            try {
                $type->$operation('1850327414660', DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])->getDatabasePlatform());
                test()->fail('Expected a safe conversion failure.');
            } catch (IdentifierConversionException $exception) {
                expect($exception->getPrevious())->toBeNull();
                foreach ($exception->getTrace() as $frame) {
                    if (str_starts_with($frame['class'] ?? '', 'Stdnum\\Doctrine\\') && isset($frame['args'][0])) {
                        expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});

it('redacts explicit registries holding foreign application type state on registration failure', function (): void {
    $old = ini_set('zend.exception_ignore_args', '0');
    $foreign = new class () extends StringType {
        public string $sensitive = '1850327414660';
    };
    $registry = new TypeRegistry(['stdnum_ro_cnp' => $foreign]);
    try {
        foreach (['assertCompatible', 'registerAll'] as $operation) {
            try {
                IdentifierTypeRegistry::$operation($registry);
                test()->fail('Expected the foreign registration to conflict.');
            } catch (LogicException $exception) {
                $observed = 0;
                foreach ($exception->getTrace() as $frame) {
                    if (($frame['class'] ?? '') === IdentifierTypeRegistry::class) {
                        expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                        $observed++;
                    }
                }
                expect($observed)->toBeGreaterThan(0);
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $old);
    }
});

it('exposes malformed lookup input as a DBAL conversion exception for entity resolution', function (): void {
    $type = new \Stdnum\Doctrine\Types\Generated\RoCnpType();
    try {
        $type->convertToDatabaseValue('?', new \Doctrine\DBAL\Platforms\PostgreSQLPlatform());
        test()->fail('Malformed lookup value passed DBAL conversion.');
    } catch (\Doctrine\DBAL\Types\ConversionException $error) {
        expect($error)->toBeInstanceOf(\Stdnum\Doctrine\IdentifierConversionException::class)
            ->and($error->direction)->toBe('to_database')
            ->and($error->getPrevious())->toBeNull()
            ->and($error->getMessage())->not->toContain('?');
    }
});
