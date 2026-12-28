<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration\SymfonyApplication;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Stdnum\RO\Cnp\Symfony\CnpConstraint;
use Stdnum\Support\Clock;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Process\Process;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\ContainerConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;

/** Constraints that outlive the request that created them, in a metadata cache or in a worker. */
final class CachedConstraintTest extends TestCase
{
    public function testCnpConstraintCachedByAnEarlierReleaseNeverValidates(): void
    {
        // Serialized by v0.5.1 for #[CnpConstraint(minAge: 18)]. PHP restores it without calling the constructor.
        $cached = @unserialize('O:35:"Stdnum\RO\Cnp\Symfony\CnpConstraint":10:{'
            .'s:7:"payload";N;s:6:"groups";a:1:{i:0;s:7:"Default";}'
            .'s:7:"message";s:43:"The value is not a valid CNP: {{ reason }}.";'
            .'s:13:"genderMessage";s:51:"The CNP must encode a {{ expected_gender }} person.";'
            .'s:13:"minAgeMessage";s:53:"The CNP must encode an age of at least {{ min_age }}.";'
            .'s:13:"maxAgeMessage";s:52:"The CNP must encode an age of at most {{ max_age }}.";'
            .'s:6:"minAge";i:18;s:6:"maxAge";N;s:6:"gender";N;s:3:"now";N;}');
        self::assertInstanceOf(CnpConstraint::class, $cached);
        foreach ([new ConstraintValidatorFactory(), new ContainerConstraintValidatorFactory(new Container())] as $factory) {
            $validator = Validation::createValidatorBuilder()->setConstraintValidatorFactory($factory)->getValidator();
            foreach (['1850314011238', 'malformed', '', null] as $value) {
                $violations = null;
                try {
                    $violations = $validator->validate($value, $cached);
                } catch (\Throwable) {
                    // The validator that this constraint names no longer exists.
                }
                self::assertNull($violations, 'A cached constraint without a validator must not return a result.');
            }
        }
    }

    public function testRequirementsWithoutTheirOwnDayFollowTheDayOfEachValidation(): void
    {
        $program = <<<'PHP'
use Stdnum\Semantic\PersonalRequirements;
use Stdnum\Symfony\Validator\Identifier;
use Symfony\Component\Validator\Validation;
use Symfony\Component\VarExporter\VarExporter;

require $argv[1];
// Every comparison reads the current day in this class, so a copy with a movable day replaces it.
$clock = str_replace("new DateTimeImmutable('now',", "new DateTimeImmutable(\$GLOBALS['today'],", file_get_contents($argv[2]), $replaced);
if ($replaced !== 1) {
    throw new LogicException('The clock has another source.');
}
eval(substr($clock, strlen('<?php')));

final class Submission
{
    // Synthetic birth on 2008-06-15.
    #[Identifier('ro.cnp', requirements: new PersonalRequirements(minAge: 18))]
    public string $cnp = '5080615121007';

    // Synthetic birth on 2005-03-18.
    #[Identifier('pl.pesel', requirements: new PersonalRequirements(minAge: 21))]
    public string $pesel = '05231808427';

    #[Identifier('ro.cnp', requirements: new PersonalRequirements(new DateTimeImmutable('2026-06-14 UTC'), minAge: 18))]
    public string $fixed = '5080615121007';
}

$submission = new Submission();
$validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
$codes = static function (?callable $restore = null) use ($submission, $validator): array {
    $codes = [];
    foreach (['cnp', 'pesel', 'fixed'] as $property) {
        $violations = $restore === null
            ? $validator->validateProperty($submission, $property)
            : $validator->validate($submission->$property, $restore($property));
        $codes[$property] = array_map(static fn ($violation): ?string => $violation->getCode(), iterator_to_array($violations));
    }

    return $codes;
};

$today = '2026-03-17';
$result = ['earlier day' => $codes()];
$serialized = $exported = [];
foreach (['cnp', 'pesel', 'fixed'] as $property) {
    $constraint = $validator->getMetadataFor($submission)->getPropertyMetadata($property)[0]->getConstraints()[0];
    $serialized[$property] = serialize($constraint);
    $exported[$property] = VarExporter::export($constraint);
}
$today = '2026-06-15';
$result['same process'] = $codes();
$result['serialized'] = $codes(static fn (string $property): Identifier => unserialize($serialized[$property]));
$result['exported'] = $codes(static fn (string $property): Identifier => eval('return '.$exported[$property].';'));
echo json_encode($result, JSON_THROW_ON_ERROR);
PHP;
        $environment = getenv('STDNUM_SYMFONY_ENV') ?: dirname(__DIR__, 3);
        $process = new Process([PHP_BINARY, '-r', $program, '--', $environment.'/vendor/autoload.php', (new ReflectionClass(Clock::class))->getFileName()]);
        $failure = ['requirement_mismatch'];
        $later = ['cnp' => [], 'pesel' => [], 'fixed' => $failure];
        self::assertSame([
            'earlier day' => ['cnp' => $failure, 'pesel' => $failure, 'fixed' => $failure],
            'same process' => $later,
            'serialized' => $later,
            'exported' => $later,
        ], json_decode($process->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR));
    }
}
