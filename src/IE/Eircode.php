<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IE;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Postal\PostalFormat;
use Stdnum\Postal\PostalValue;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stringable;

/** @see docs/reference/ie.md#ie-eircode-provenance */
#[NumberType(iso: Iso::IE, kind: Kind::PostalRouting, name: 'Irish Eircode', localName: 'Eircode')]
final readonly class Eircode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    private const CHARACTERS = '0123456789ACDEFHKNPRTVWXY';

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidEircodeException::inputTooLarge($value);
        }
        // Eircode recommends treating an O entered in place of zero as zero.
        $upper = str_replace('O', '0', strtoupper($value));
        if (strlen($upper) !== 7 && preg_match('/\A[A-Z0-9]+\z/D', $upper) === 1) {
            throw new InvalidEircodeException($value, GenericInvalidReason::InvalidLength, 'A compact Eircode has seven characters.');
        }
        $compact = str_replace(' ', '', $upper);
        if (preg_match('/\A(?:[A-Z][0-9]{2}|D6W) ?[A-Z0-9]{4}\z/D', $upper) !== 1 || strspn($compact, self::CHARACTERS) !== 7) {
            throw new InvalidEircodeException($value, GenericInvalidReason::InvalidFormat, 'An Eircode requires a routing key and four unique identifier characters.');
        }
        $this->value = $compact;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $value = 'A65';
        for ($i = 0; $i < 4; $i++) {
            $value .= self::CHARACTERS[$rng->nextInt(0, strlen(self::CHARACTERS) - 1)];
        }

        return new static($value);
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return match ($format) {
            PostalFormat::Raw => $this->value,
            PostalFormat::Masked => Mask::window($this->value),
            PostalFormat::Separated => substr($this->value, 0, 3).' '.substr($this->value, 3),
        };
    }
}
