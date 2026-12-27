<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Laravel\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Stdnum\Contract\Validator;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\InputTypeException;
use Stdnum\Integration\ReasonCode;
use Stdnum\InvalidNumberException;

/**
 * Canonical text storage for one registered identifier, selected in model metadata.
 *
 * @implements CastsAttributes<Validator, mixed>
 */
final readonly class IdentifierCast implements CastsAttributes, SerializesCastableAttributes
{
    /** Eloquent must not reassign a parsed object merely because it was read. */
    public bool $withoutObjectCaching;

    private IdentifierCodec $codec;

    /**
     * @throws InvalidArgumentException for an unknown selector or a second argument.
     * @throws \Stdnum\MissingResourceException when a bundled data file cannot be read.
     */
    public function __construct(string $type)
    {
        // Eloquent passes every comma-separated argument, and PHP drops the surplus silently.
        if (func_num_args() > 1) {
            throw new InvalidArgumentException('IdentifierCast accepts only a registered identifier selector.');
        }
        $this->withoutObjectCaching = true;
        $this->codec = new IdentifierCodec($type);
    }

    /**
     * All four arguments are supplied by Eloquent; model and attributes hold input.
     *
     * @param array<string, mixed> $attributes
     */
    public function get(
        #[\SensitiveParameter] Model $model,
        #[\SensitiveParameter] string $key,
        #[\SensitiveParameter] mixed $value,
        #[\SensitiveParameter] array $attributes,
    ): ?Validator {
        if ($value === null) {
            return null;
        }
        if (! is_string($value)) {
            throw new IdentifierCastException($this->codec->id, 'invalid_type', 'read');
        }

        return $this->parse($value, 'read');
    }

    /** @param array<string, mixed> $attributes */
    public function set(
        #[\SensitiveParameter] Model $model,
        #[\SensitiveParameter] string $key,
        #[\SensitiveParameter] mixed $value,
        #[\SensitiveParameter] array $attributes,
    ): ?string {
        if ($value === null) {
            return null;
        }

        return $this->parse($value, 'write')->compact();
    }

    /** @param array<string, mixed> $attributes */
    public function serialize(
        #[\SensitiveParameter] Model $model,
        #[\SensitiveParameter] string $key,
        #[\SensitiveParameter] mixed $value,
        #[\SensitiveParameter] array $attributes,
    ): ?string {
        if ($value === null) {
            return null;
        }
        return $this->parse($value, 'serialize')->compact();
    }

    private function parse(#[\SensitiveParameter] mixed $value, string $direction): Validator
    {
        try {
            return $this->codec->parse($value);
        } catch (InvalidNumberException $error) {
            throw new IdentifierCastException($this->codec->id, ReasonCode::for($error->reason), $direction);
        } catch (InputTypeException $error) {
            throw new IdentifierCastException($this->codec->id, $error->reason, $direction);
        }
    }
}
