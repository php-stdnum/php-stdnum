<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Laravel\Validation;

use Illuminate\Container\Container;
use Illuminate\Contracts\Translation\Translator;
use Stdnum\Integration\ReasonCode;

/** Resolve locale at failure time; application catalogues can override each type. */
final class Messages
{
    public static function text(string $id, string $reason, ?Translator $translator = null): string
    {
        $token = ReasonCode::messageKey($reason);
        $container = class_exists(Container::class) ? Container::getInstance() : null;
        if ($translator === null && $container?->bound('translator')) {
            $candidate = $container->make('translator');
            if ($candidate instanceof Translator) {
                $translator = $candidate;
            }
        }

        if ($translator !== null) {
            foreach (["types.$id.$token", $token, 'invalid_identifier'] as $key) {
                $key = 'stdnum::validation.'.$key;
                $message = $translator->get($key);
                if (is_string($message) && $message !== $key) {
                    return $message;
                }
            }
        }

        // The object rule is usable without the provider or published resources.
        /** @var array<string, string> $english */
        $english = require __DIR__.'/../../../resources/lang/en/validation.php';

        return $english[$token] ?? $english['invalid_identifier'];
    }
}
