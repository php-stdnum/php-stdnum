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
 * Argentine CBU structure and two independent block controls, retaining zeros.
 * Institution, branch and account fields are textual codes without allocation,
 * account-existence, ownership or transfer-eligibility inference.
 * [CORROBORATED:ar-cbu-virtual-marker-separation] The sourced CVU marker grounds
 * this type's identity boundary; no explicit historical CBU-prefix ban is claimed.
 * Sources, rules and limitations: docs/reference/ar.md#ar-cbu-provenance.
 *
 * @link https://www.bcra.gob.ar/clave-bancaria-uniforme-cbu/ CBU identity and width
 * @link https://www.bcra.gob.ar/archivos/Pdfs/Texord/t-snp-spd.pdf CBU blocks and distinct CVU marker
 * @link https://www.bcra.gob.ar/archivos/Pdfs/Medios_pago/SNP3016.pdf CIMPRA016 section 4 control procedure
 */
#[NumberType(iso: Iso::AR, kind: Kind::Bank, name: 'Argentine CBU', localName: 'Clave Bancaria Uniforme', abbreviation: 'CBU', id: 'ar.cbu')]
final readonly class Cbu implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = CbuFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidCbuException::inputTooLarge($value);
            }
            if (preg_match('/\A[0-9]+\z/D', $value) !== 1) {
                throw InvalidCbuException::invalidFormat($value);
            }
            if (strlen($value) !== 22) {
                throw InvalidCbuException::invalidLength($value);
            }
            if (str_starts_with($value, '000')) {
                throw InvalidCbuException::invalidComponent($value);
            }
            $firstControl = CbuChecksum::checkDigit(substr($value, 0, 7));
            $secondControl = CbuChecksum::checkDigit(substr($value, 8, 13));
            if ($firstControl !== (int) $value[7] || $secondControl !== (int) $value[21]) {
                throw InvalidCbuException::invalidChecksum($value);
            }
            $this->value = $value;
        } catch (InvalidCbuException $exception) {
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
        } catch (InvalidCbuException) {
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
        } catch (InvalidCbuException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Local controls only, without bank/account attribution. */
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
        $institution = str_pad((string) $rng->nextInt(1, 999), 3, '0', STR_PAD_LEFT);
        $digits = '';
        for ($position = 0; $position < 17; $position++) {
            $digits .= (string) $rng->nextInt(0, 9);
        }
        $firstBody = $institution.substr($digits, 0, 4);
        $secondBody = substr($digits, 4, 13);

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

    public function getInstitutionCode(): string
    {
        return substr($this->value, 0, 3);
    }

    public function getBranchCode(): string
    {
        return substr($this->value, 3, 4);
    }

    public function getAccountIdentification(): string
    {
        return substr($this->value, 8, 13);
    }

    public function getFirstCheckDigit(): string
    {
        return $this->value[7];
    }

    public function getSecondCheckDigit(): string
    {
        return $this->value[21];
    }

    public function format(#[\SensitiveParameter] CbuFormat $format = CbuFormat::Raw): string
    {
        return match ($format) {
            CbuFormat::Raw => $this->value,
            CbuFormat::Masked => Mask::window($this->value),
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
