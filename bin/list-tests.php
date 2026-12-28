<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use PHPUnit\Event\Facade;
use PHPUnit\Event\TestSuite\Filtered;
use PHPUnit\Event\TestSuite\FilteredSubscriber;
use Stdnum\Registry\Registry;

// Bootstrap for a separate --list-tests pass. Filtered excludes the live group from phpunit.xml.
// Pest writes TestDox descriptions to JUnit, including each data set, instead of PHP method names.
Facade::instance()->registerSubscriber(new class () implements FilteredSubscriber {
    public function notify(Filtered $event): void
    {
        $root = dirname(__DIR__);
        if ((new ReflectionClass(Registry::class))->getFileName() !== $root.'/src/Registry/Registry.php') {
            throw new RuntimeException('The autoloader resolved a different checkout.');
        }
        $cases = [];
        foreach ($event->testSuite()->tests() as $test) {
            $class = $test->className();
            $name = $test->testDox()->prettifiedMethodName();
            $path = $test->testDox()->prettifiedClassName();
            $pest = str_starts_with($class, 'P\\');
            $source = realpath($pest ? $path : $test->file());
            if (! $source || ! str_starts_with($source, $root.'/tests/')) {
                throw new RuntimeException('A test comes from outside this checkout.');
            }
            $id = ($pest ? substr($class, 2) : $class).'::'.$name;
            if (isset($cases[$id])) {
                throw new RuntimeException('Two discovered cases share a JUnit name: '.$id);
            }
            $cases[$id] = str_replace($root.'/', '', $path).'::'.$name;
        }

        $list = json_encode(['root' => $root, 'lock' => hash_file('sha256', $root.'/composer.lock'), 'cases' => $cases], JSON_THROW_ON_ERROR);
        if (! $cases || file_put_contents(getenv('STDNUM_TEST_LIST'), $list) !== strlen($list)) {
            throw new RuntimeException('Could not write the complete test list.');
        }
    }
});
