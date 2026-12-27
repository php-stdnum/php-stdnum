<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CL;

use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
use Stdnum\Algorithm\Weighted;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Chilean taxpayer registration number (docs/reference/cl.md#cl-rut-provenance).
 *
 * @see https://www.sii.cl/declaraciones_juradas/ingreso_upload_f3500.html
 */
#[NumberType(iso: Iso::CL, kind: Kind::Tax, name: 'Chilean taxpayer registration number', localName: 'Rol Único Tributario', abbreviation: 'RUT', additionalKinds: [Kind::Person, Kind::Company], id: 'cl.rut')]
final readonly class Rut implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = RutFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidRutException::inputTooLarge($value);
        }
        if (preg_match('/\A([0-9]{1,3}(?:\.[0-9]{3})+|[0-9]+)-([0-9Kk])\z/', $value, $parts) === 1) {
            $canonical = str_replace('.', '', $parts[1]).strtoupper($parts[2]);
        } elseif (preg_match('/\A[0-9]+[Kk]?\z/', $value) === 1) {
            $canonical = strtoupper($value);
        } else {
            throw InvalidRutException::invalidFormat($value);
        }
        $width = strlen($canonical);
        if ($width < 2 || $width > 9) {
            throw InvalidRutException::invalidLength($value);
        }
        $body = substr($canonical, 0, -1);
        if ((int) $body === 0) {
            throw InvalidRutException::invalidComponent($value);
        }
        if (self::checkCharacter($body) !== $canonical[-1]) {
            throw InvalidRutException::invalidChecksum($value);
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
        } catch (InvalidRutException) {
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
        } catch (InvalidRutException $exception) {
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
        $body = (string) Fake::rng($seed)->nextInt(10_000_000, 19_999_999);

        return new static($body.self::checkCharacter($body));
    }

    private static function checkCharacter(#[\SensitiveParameter] string $body): string
    {
        $sum = Weighted::sum(str_pad($body, 8, '0', STR_PAD_LEFT), [3, 2, 7, 6, 5, 4, 3, 2]);

        return '0K987654321'[$sum % 11];
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Rut has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] RutFormat $format = RutFormat::Raw): string
    {
        return match ($format) {
            RutFormat::Raw => $this->value(),
            RutFormat::Masked => Mask::window($this->value()),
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
