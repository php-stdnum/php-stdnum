<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\TestCase;
use Stdnum\Laravel\Casts\IdentifierCast;
use Stdnum\Laravel\Resources\IdentifierResource;
use Stdnum\Laravel\Rules\IdentifierRule;
use Stdnum\NO\Vat;

final class NoVatZeroRecord extends Model
{
    protected $table = 'no_vat_zero';
    public $timestamps = false;
    protected $guarded = [];
}

final class NorwegianVatSuite extends TestCase
{
    private const INPUT = 'NO 000 000 019 MVA (VAT)';
    private const CANONICAL = '000000019MVA';
    private const MASK = '0*******9MVA';

    public function testZeroThroughObjectDeclarativeRulesAndRealFormRequest(): void
    {
        $value = Vat::parse(self::INPUT);
        self::assertSame(self::CANONICAL, $value->compact());
        foreach (['object', 'declarative'] as $mode) {
            $app = identifierTestApp('no.vat', $mode);
            try {
                $factory = $app->make('validator');
                $rule = $mode === 'object' ? IdentifierRule::for('no.vat') : 'stdnum:no.vat';
                foreach ([self::INPUT, self::CANONICAL, $value] as $input) {
                    self::assertTrue($factory->make(['id' => $input], ['id' => [$rule]])->passes());
                }
                foreach ([self::INPUT, self::CANONICAL] as $input) {
                    $reply = submitIdentifierRequest($app, ['identifier' => $input]);
                    self::assertSame(200, $reply->getStatusCode(), $reply->getContent());
                    self::assertSame(['valid' => true], json_decode($reply->getContent(), true, flags: JSON_THROW_ON_ERROR));
                }
                self::assertTrue($factory->make(['id' => '000000019'], ['id' => [$rule]])->fails());
                self::assertTrue($factory->make(['id' => Stdnum\NO\Organisasjonsnummer::parse('000000019')], ['id' => [$rule]])->fails());
            } finally {
                removeIdentifierTestApp($app, $this);
            }
        }
    }

    private function http($app, string $path, $resource): array
    {
        Route::get($path, static fn () => $resource);
        $request = Request::create($path, 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
        $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
        $reply = $kernel->handle($request);
        $kernel->terminate($request, $reply);
        self::assertSame(200, $reply->getStatusCode(), $reply->getContent());

        return json_decode($reply->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testZeroThroughSqliteEloquentAndRealHttpResources(): void
    {
        $value = Vat::parse(self::INPUT);
        self::assertSame(self::CANONICAL, $value->compact());
        $app = identifierTestApp('no.vat');
        try {
            $app['config']->set('database.default', 'sqlite');
            $app['config']->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
            $app['db']->connection()->getSchemaBuilder()->create('no_vat_zero', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('identifier', 12)->nullable();
            });
            $model = (new NoVatZeroRecord())->mergeCasts(['identifier' => IdentifierCast::class.':no.vat']);
            $model->identifier = self::INPUT;
            self::assertSame(self::CANONICAL, $model->getAttributes()['identifier']);
            self::assertTrue($model->save());
            self::assertSame(self::CANONICAL, $app['db']->table('no_vat_zero')->value('identifier'));
            self::assertSame(12, $app['db']->selectOne('SELECT length(identifier) AS value FROM no_vat_zero')->value);
            self::assertSame('text', $app['db']->selectOne('SELECT typeof(identifier) AS value FROM no_vat_zero')->value);
            $loaded = $model->fresh();
            self::assertSame(Vat::class, $loaded->identifier::class);
            self::assertSame(self::CANONICAL, $loaded->identifier->compact());
            $loaded->identifier = null;
            self::assertTrue($loaded->save());
            self::assertNull($loaded->fresh()->identifier);
            self::assertNull($app['db']->table('no_vat_zero')->value('identifier'));
            self::assertSame(['data' => ['type' => 'no.vat', 'value' => self::MASK]], $this->http($app, '/zero-masked', IdentifierResource::masked($value)));
            self::assertSame(['data' => ['type' => 'no.vat', 'value' => self::CANONICAL]], $this->http($app, '/zero-canonical', IdentifierResource::canonical($value)));
            self::assertSame(['data' => ['type' => 'no.vat', 'value' => self::MASK, 'metadata' => ['iso' => 'NO', 'kinds' => ['vat']]]], $this->http($app, '/zero-metadata', IdentifierResource::masked($value, metadata: ['iso', 'kinds'])));
            self::assertSame(self::CANONICAL, $value->jsonSerialize());
        } finally {
            $app['db']->disconnect();
            Model::unsetConnectionResolver();
            Model::unsetEventDispatcher();
            removeIdentifierTestApp($app, $this);
        }
    }
}
