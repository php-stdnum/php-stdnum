<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Laravel;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Stdnum\RO\Cnp\Enum\Gender;

/**
 * Registers a string-based `cnp` validator that accepts comma-separated tags:
 *
 *   'cnp' => 'required|cnp'
 *   'cnp' => 'required|cnp:adult'              // minAge = 18
 *   'cnp' => 'required|cnp:minor'              // maxAge = 17
 *   'cnp' => 'required|cnp:female'             // gender = Female
 *   'cnp' => 'required|cnp:male'               // gender = Male
 *   'cnp' => 'required|cnp:adult,female'
 *
 * Tags are case-insensitive. Use the `CnpRule` class directly for richer
 * constructor-based configuration (custom thresholds, injectable `now`).
 *
 * The `no-nif` and `allow-nif` tags are accepted compatibility spellings.
 * Both validate only CNP. Select ro.nif for the separate ANAF NIF
 * ({@see \Stdnum\RO\Nif}).
 *
 * Any OTHER unrecognised tag is refused with an exception naming it and the
 * accepted vocabulary ({@see CnpRule::fromTags()}). Silently dropping it would
 * let `cnp:adlut` validate less than the developer wrote with nothing saying so —
 * fail-open, in the direction that lets bad input through.
 *
 * A failing value shows {@see MESSAGE} — "The cnp must be a valid CNP.", or for
 * `cnp:adult` "The cnp must be a valid CNP that encodes an age of at least 18." —
 * unless the application defines its own message: an inline one,
 * `validation.custom.<attribute>.cnp`, or `validation.cnp` (which may use the
 * `:requirement` placeholder too). Without a default, Laravel would show the bare
 * key "validation.cnp".
 */
final class CnpServiceProvider extends ServiceProvider
{
    /**
     * The rule's default message. `:requirement` is replaced with what the rule's
     * tags ask for ({@see CnpRule::requirement()}).
     */
    public const MESSAGE = 'The :attribute must be :requirement.';

    public function boot(): void
    {
        // The third argument of Validator::extend() is the rule's default message
        // (Illuminate\Contracts\Validation\Factory::extend($rule, $extension,
        // $message = null)). Laravel uses it only when no inline message,
        // `validation.custom.<attribute>.cnp` or `validation.cnp` exists.
        //
        // Both closures declare every argument Laravel passes, and mark each that holds the
        // input (docs/development/architecture.md#privacy-and-disclosure): PHP records the arguments a caller passes beyond the declared
        // ones too, in this frame, and only a declared parameter can be marked. Laravel
        // calls the extension with ($attribute, $value, $parameters, $validator) and the
        // replacer with ($message, $attribute, $rule, $parameters, $validator); the
        // validator holds the whole request, and the message is filled in before the
        // replacer sees it — an application message may name the value with `:input`.
        // Wildcard attributes can include submitted array keys. The rule name and its tags
        // come from the application's validation configuration.
        Validator::extend('cnp', function (#[\SensitiveParameter] string $attribute, #[\SensitiveParameter] mixed $value, array $parameters, #[\SensitiveParameter] mixed $validator = null): bool {
            return self::ruleFromTags(self::tags($parameters))->failureMessage($value) === null;
        }, self::MESSAGE);

        // A replacer fills `:requirement` from the tags, as Laravel's own rules fill
        // `:min` or `:format`. It replaces that placeholder and nothing else, so a
        // message the application wrote without it is shown as written.
        Validator::replacer('cnp', function (#[\SensitiveParameter] string $message, #[\SensitiveParameter] string $attribute, string $rule, array $parameters, #[\SensitiveParameter] mixed $validator = null): string {
            return str_replace(':requirement', self::ruleFromTags(self::tags($parameters))->requirement(), $message);
        });
    }

    /**
     * Laravel hands rule parameters as a plain array; keep only the string tags so
     * ruleFromTags() receives the list<string> it expects.
     *
     * @param array<mixed> $parameters
     *
     * @return list<string>
     */
    private static function tags(array $parameters): array
    {
        return array_values(array_filter($parameters, is_string(...)));
    }

    /**
     * @param list<string> $tags
     */
    private static function ruleFromTags(array $tags): CnpRule
    {
        // The vocabulary and the refusal live on CnpRule, so the string-rule path
        // and a directly-constructed rule cannot drift apart.
        return CnpRule::fromTags($tags);
    }

}
