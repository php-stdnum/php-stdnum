<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AR;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\AR\Internal\CbuChecksum;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Argentine CVU structure and two independent BCRA block controls, retaining zeros.
 * PSP and customer fields are textual codes without allocation, authorization,
 * account-existence, ownership or transaction-eligibility inference.
 * Sources, rules and limitations: docs/reference/ar.md#ar-cvu-provenance.
 *
 * @link https://www.bcra.gob.ar/clave-virtual-uniforme-cvu/ CVU identity and width
 * @link https://www.bcra.gob.ar/archivos/Pdfs/Texord/t-snp-spd.pdf Section 2.3 formation and CBU controls
 * @link https://www.bcra.gob.ar/archivos/Pdfs/comytexord/a7533.pdf Consolidated CVU rules
 */
#[NumberType(iso: Iso::AR, kind: Kind::Bank, name: 'Argentine CVU', localName: 'Clave Virtual Uniforme', abbreviation: 'CVU', id: 'ar.cvu')]
final readonly class Cvu implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = CvuFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidCvuException::inputTooLarge($value);
            }
            if (preg_match('/\A[0-9]+\z/D', $value) !== 1) {
                throw InvalidCvuException::invalidFormat($value);
            }
            if (strlen($value) !== 22) {
                throw InvalidCvuException::invalidLength($value);
            }
            if (! str_starts_with($value, '000') || $value[8] !== '0') {
                throw InvalidCvuException::invalidComponent($value);
            }
            $firstControl = CbuChecksum::checkDigit(substr($value, 0, 7));
            $secondControl = CbuChecksum::checkDigit(substr($value, 8, 13));
            if ($firstControl !== (int) $value[7] || $secondControl !== (int) $value[21]) {
                throw InvalidCvuException::invalidChecksum($value);
            }
            $this->value = $value;
        } catch (InvalidCvuException $exception) {
            throw $exception->forInput($value);
        }
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidCvuException) {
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
        } catch (InvalidCvuException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Local controls only, without PSP/account attribution. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /**
     * Synthetic fields and controls only; no assignment or payment promise.
     * now is accepted for the common Faker contract and ignored.
     */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $digits = '';
        for ($position = 0; $position < 16; $position++) {
            $digits .= (string) $rng->nextInt(0, 9);
        }
        $firstBody = '000'.substr($digits, 0, 4);
        $secondBody = '0'.substr($digits, 4, 12);

        return new static($firstBody.CbuChecksum::checkDigit($firstBody).$secondBody.CbuChecksum::checkDigit($secondBody));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function getPspCode(): string
    {
        return substr($this->value, 3, 4);
    }

    public function getCustomerReference(): string
    {
        return substr($this->value, 9, 12);
    }

    public function getFirstCheckDigit(): string
    {
        return $this->value[7];
    }

    public function getSecondCheckDigit(): string
    {
        return $this->value[21];
    }

    public function format(#[\SensitiveParameter] CvuFormat $format = CvuFormat::Raw): string
    {
        return match ($format) {
            CvuFormat::Raw => $this->value,
            CvuFormat::Masked => Mask::window($this->value),
        };
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
