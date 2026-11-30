<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Faker\Generator;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use Stdnum\FakerPHP\IdentifierProvider;
use Stdnum\US\Passport;
use Stdnum\US\PassportFormat;

final class FakerFactoryRecord extends Model
{
}

final class IdentifierFactory extends Factory
{
    protected $model = FakerFactoryRecord::class;

    public function definition(): array
    {
        return ['identifier' => $this->faker->stdnumIdentifier('us.passport', seed: 42)];
    }
}

final class FakerFactorySuite extends TestCase
{
    public function testExplicitFactoryAndLocaleHelperRegistration(): void
    {
        $app = identifierTestApp();
        try {
            $app['config']->set('app.faker_locale', 'fr_FR');
            $generator = $app->make(Generator::class);
            $helper = fake();
            $second = fake('en_GB');
            self::assertSame($helper, fake('fr_FR'));
            self::assertNotSame($helper, $second);
            self::assertNotSame($helper, $generator);
            foreach ([$generator, $helper, $second] as $instance) {
                $this->assertFormatterAbsent($instance);
            }

            self::assertTrue(class_exists(IdentifierProvider::class), 'The installed stdnum package must supply the optional provider.');
            self::assertSame(
                realpath(getenv('STDNUM_APP_VENDOR').'/php-stdnum/php-stdnum/src/FakerPHP/IdentifierProvider.php'),
                (new ReflectionClass(IdentifierProvider::class))->getFileName(),
            );
            $generator->addProvider(new IdentifierProvider());
            $expected = Passport::fake(seed: 42);
            $factory = IdentifierFactory::new();
            foreach ([$factory->raw()['identifier'], $factory->make()->getAttribute('identifier')] as $number) {
                self::assertInstanceOf(Passport::class, $number);
                self::assertTrue($number->value() === $expected->value());
                self::assertSame($expected->compact(), (string) $number);
                self::assertSame(json_encode($expected->compact(), JSON_THROW_ON_ERROR), json_encode($number, JSON_THROW_ON_ERROR));
                self::assertSame(str_repeat('*', strlen($expected->compact())), $number->format(PassportFormat::Masked));
            }
            $this->assertFormatterAbsent($helper);
            $this->assertFormatterAbsent($second);
            $helper->addProvider(new IdentifierProvider());
            self::assertTrue(fake()->stdnumIdentifier('us.passport', seed: 42)->value() === $expected->value());
            $this->assertFormatterAbsent($second);
            $second->addProvider(new IdentifierProvider());
            self::assertTrue(fake('en_GB')->stdnumIdentifier('us.passport', seed: 42)->value() === $expected->value());
            self::assertSame('fr_FR', $app['config']->get('app.faker_locale'));
            self::assertIsString($generator->city());
        } finally {
            removeIdentifierTestApp($app, $this);
        }
    }

    private function assertFormatterAbsent(Generator $generator): void
    {
        try {
            $generator->getFormatter('stdnumIdentifier');
            self::fail('The stdnum formatter was already registered on this generator.');
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString('stdnumIdentifier', $error->getMessage());
        }
    }
}
