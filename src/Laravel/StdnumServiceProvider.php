<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Laravel;

use Illuminate\Contracts\Validation\Factory;
use Illuminate\Support\ServiceProvider;
use Stdnum\Laravel\Validation\DeclarativeRule;

/** Generic validation and namespaced catalogues; no global validator replacement. */
final class StdnumServiceProvider extends ServiceProvider
{
    public const MESSAGE = ':stdnum_message';

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../../resources/lang', 'stdnum');
        // Register once Laravel needs a validator. An application may never resolve one.
        $this->callAfterResolving('validator', static function (Factory $factory): void {
            $bridge = new DeclarativeRule();
            $factory->extend('stdnum', $bridge->validate(...), self::MESSAGE);
            $factory->replacer('stdnum', $bridge->replace(...));
        });
    }
}
