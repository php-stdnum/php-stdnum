<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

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
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * US SAM.gov Unique Entity ID.
 *
 * @see https://www.gsa.gov/system/files/To_Publish_-_FAQs_from_Unique_Entity_ID_Forum.pdf
 * @see docs/reference/us.md#us-uei-provenance
 */
#[NumberType(iso: Iso::US, kind: Kind::Company, name: 'US SAM.gov Unique Entity ID', abbreviation: 'UEI', additionalKinds: [Kind::Person], id: 'us.uei')]
final readonly class Uei implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = UeiFormat::class;

    private const ALPHABET = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidUeiException::inputTooLarge($value);
        }
        $canonical = strtoupper($value);
        if (preg_match('/\A[0-9A-HJ-NP-Z]+\z/D', $canonical) !== 1) {
            throw InvalidUeiException::invalidFormat($value);
        }
        if (strlen($value) !== 12) {
            throw InvalidUeiException::invalidLength($value);
        }

        if ($canonical[0] === '0' || ! ctype_digit($canonical[11])
            || preg_match('/[0-9]{9}/', $canonical) === 1) {
            throw InvalidUeiException::invalidFormat($value);
        }

        if (self::control(substr($canonical, 0, -1)) !== (int) $canonical[11]) {
            throw InvalidUeiException::invalidChecksum($value);
        }

        $this->number = new SensitiveParameterValue($canonical);
    }

    private static function control(#[\SensitiveParameter] string $body): int
    {
        $total = 0;
        foreach (str_split($body) as $offset => $character) {
            $total += (ord($character) * ($offset + 1)) % 10;
        }
        // Eleven single-digit contributions sum to at most 99. Subsequent
        // reductions use the decimal digits themselves, in left-to-right order.
        while ($total >= 10) {
            $total = intdiv($total, 10) + ((2 * ($total % 10)) % 10);
        }

        return $total;
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidUeiException) {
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
        } catch (InvalidUeiException $exception) {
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
        $body = '';
        for ($position = 1; $position <= 11; $position++) {
            // A letter in position five excludes a nine-digit run even when
            // it ends at the decimal control, and a domestic CAGE prefix.
            $first = match ($position) {
                1 => 1,
                5 => 10,
                default => 0,
            };
            $body .= self::ALPHABET[$rng->nextInt($first, 33)];
        }

        return new static($body.self::control($body));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('UEI has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] UeiFormat $format = UeiFormat::Raw): string
    {
        return match ($format) {
            UeiFormat::Raw => $this->value(),
            UeiFormat::Masked => Mask::window($this->value()),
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
