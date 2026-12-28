<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Doctrine\Types;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;
use LogicException;
use Stdnum\Contract\Validator;
use Stdnum\Doctrine\IdentifierConversionException;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\InputTypeException;
use Stdnum\Integration\ReasonCode;
use Stdnum\InvalidNumberException;
use Stdnum\Support\InputBound;

/**
 * Stateless DBAL flyweight. Generated subclasses fix identity; no per-column
 * selector, parser options, clock, codec or personal input is kept on the type.
 * The unmarked AbstractPlatform callback arguments hold SQL dialect/schema metadata.
 *
 * Use a generated type. For a column with rules of your own, extend Doctrine's
 * {@see Type} and let a generated type convert the value.
 */
abstract class AbstractIdentifierType extends Type
{
    public const string TYPE_ID = '';

    public const string IDENTIFIER_CLASS = '';

    public const string TYPE_NAME = '';

    /** @param array<string, mixed> $column */
    final public function getSQLDeclaration(#[\SensitiveParameter] array $column, AbstractPlatform $platform): string
    {
        $column['length'] ??= InputBound::MAX_INPUT_LENGTH;

        return $platform->getStringTypeDeclarationSQL($column);
    }

    /** DBAL 3's required name method; harmless compatibility method on DBAL 4. */
    final public function getName(): string
    {
        return static::TYPE_NAME;
    }

    /** DBAL 3 recovers the type via DC2Type; DBAL 4 compares SQL declarations. */
    final public function requiresSQLCommentHint(AbstractPlatform $platform): bool
    {
        return true;
    }

    final public function convertToPHPValue(#[\SensitiveParameter] mixed $value, AbstractPlatform $platform): ?Validator
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value)) {
            throw new IdentifierConversionException(static::TYPE_ID, 'from_database', 'invalid_type');
        }

        return $this->parse($value, 'from_database');
    }

    final public function convertToDatabaseValue(#[\SensitiveParameter] mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->parse($value, 'to_database')->compact();
    }

    private function parse(#[\SensitiveParameter] mixed $value, string $direction): Validator
    {
        try {
            $codec = new IdentifierCodec(static::TYPE_ID);
            if ($codec->class !== static::IDENTIFIER_CLASS) {
                throw new LogicException('The generated Doctrine identifier class does not match the registry.');
            }

            return $codec->parse($value);
        } catch (InvalidNumberException $exception) {
            throw new IdentifierConversionException(static::TYPE_ID, $direction, ReasonCode::for($exception->reason));
        } catch (InputTypeException $exception) {
            throw new IdentifierConversionException(static::TYPE_ID, $direction, $exception->reason);
        }
    }

    // Inherit getBindingType(): DBAL 3 returns an int, DBAL 4 a ParameterType enum.
    // Both already bind strings; an override would couple the adapter to one major.
}
