<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FR;

use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\DecimalString;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * French individual tax identification number (docs/reference/fr.md#fr-nif-provenance).
 *
 * @see https://www.impots.gouv.fr/sites/default/files/media/1_metier/3_partenaire/tiers_declarants/spi/algorithme_spi.pdf
 */
#[NumberType(iso: Iso::FR, kind: Kind::Tax, name: 'French individual tax identification number', localName: 'Numéro fiscal', abbreviation: 'SPI', additionalKinds: [Kind::Person], id: 'fr.nif')]
final readonly class Nif implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = NifFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidNifException::inputTooLarge($value);
        }
        if (ctype_digit($value)) {
            if (strlen($value) !== 13) {
                throw InvalidNifException::invalidLength($value);
            }
            $canonical = $value;
        } elseif (preg_match('/\A[0-9]{2} [0-9]{2} [0-9]{3} [0-9]{3} [0-9]{3}\z/D', $value) === 1) {
            $canonical = str_replace(' ', '', $value);
        } else {
            throw InvalidNifException::invalidFormat($value);
        }
        if ($canonical[0] > '3') {
            throw InvalidNifException::invalidComponent($value);
        }
        $control = DecimalString::mod(substr($canonical, 0, 10), 511);
        if ($control !== (int) substr($canonical, 10)) {
            throw InvalidNifException::invalidChecksum($value);
        }
        $this->number = new SensitiveParameterValue($canonical);
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidNifException) {
            return null;
        }
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return self::tryParse($value) !== null;
    }

    public static function check(#[\SensitiveParameter] string $value): ?InvalidReason
    {
        try {
            new self($value);

            return null;
        } catch (InvalidNifException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $body = sprintf('%d%09d', $rng->nextInt(0, 3), $rng->nextInt(0, 999_999_999));

        return new static($body.sprintf('%03d', DecimalString::mod($body, 511)));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('SPI has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] NifFormat $format = NifFormat::Raw): string
    {
        return match ($format) {
            NifFormat::Raw => $this->value(),
            NifFormat::Masked => Mask::window($this->value()),
        };
    }

    public function jsonSerialize(): string
    {
        return $this->format();
    }

    public function __toString(): string
    {
        return $this->format();
    }

    /** @return array<never, never> */
    public function __debugInfo(): array
    {
        return [];
    }
}
