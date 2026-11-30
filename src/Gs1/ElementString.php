<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Gs1;

use LogicException;
use SensitiveParameter;
use SensitiveParameterValue;
use Stdnum\GenericInvalidReason;
use Stdnum\Gs1\Internal\Fields;
use Stdnum\Gs1\Internal\Wire;
use Stdnum\InputRejection;
use Stdnum\Support\InputBound;

/** An ordered message. Both elements() and encode() explicitly disclose its contents. */
final readonly class ElementString
{
    private SensitiveParameterValue $pairs;

    /** @param list<array{string,string}> $pairs */
    private function __construct(#[SensitiveParameter] array $pairs)
    {
        $this->pairs = new SensitiveParameterValue($pairs);
    }

    public static function parse(
        #[SensitiveParameter] string $input,
        #[SensitiveParameter] Representation $representation,
        #[SensitiveParameter] Validation $validation,
    ): self {
        if (InputBound::exceeds($input)) {
            throw new InvalidElementStringException(InputRejection::TooLarge);
        }

        return self::fromElements(Wire::read($input, $representation), $validation);
    }

    /** @param array<array-key,mixed> $elements An ordered list of [AI string, field string] pairs. */
    public static function fromElements(#[SensitiveParameter] array $elements, #[SensitiveParameter] Validation $validation): self
    {
        // Even the shortest possible element uses two AI bytes and one data byte.
        if (count($elements) > intdiv(InputBound::MAX_INPUT_LENGTH, 3)) {
            throw new InvalidElementStringException(InputRejection::TooLarge);
        }
        if ($elements === [] || ! array_is_list($elements)) {
            throw new InvalidElementStringException(GenericInvalidReason::InvalidFormat);
        }

        $pairs = [];
        $bytes = 0;
        $needsSeparator = false;
        foreach ($elements as $pair) {
            if (! is_array($pair) || count($pair) !== 2 || ! array_is_list($pair)) {
                throw new InvalidElementStringException(GenericInvalidReason::InvalidFormat);
            }
            $ai = $pair[0] ?? null;
            $value = $pair[1] ?? null;
            if (! is_string($ai) || ! is_string($value)) {
                throw new InvalidElementStringException(GenericInvalidReason::InvalidFormat);
            }
            $bytes += (int) $needsSeparator + strlen($ai) + strlen($value);
            if ($bytes > InputBound::MAX_INPUT_LENGTH) {
                throw new InvalidElementStringException(InputRejection::TooLarge);
            }
            Fields::check($ai, $value, $validation);
            $needsSeparator = Fields::predefinedLength($ai) === null;
            // Rebuild by value so references in the caller's arrays cannot change validated elements.
            $pairs[] = [$ai, $value];
        }
        Fields::checkTogether($pairs, $validation);

        return new self($pairs);
    }

    /** Explicit full disclosure, preserving order, repetitions and leading zeros.
     * @return list<array{string,string}>
     */
    public function elements(): array
    {
        /** @var list<array{string,string}> */
        return $this->pairs->getValue();
    }

    /** Explicit full disclosure in the selected representation. */
    public function encode(#[SensitiveParameter] Representation $representation): string
    {
        return Wire::write($this->elements(), $representation);
    }

    /** @return array{message:string} */
    public function __debugInfo(): array
    {
        return ['message' => '[REDACTED]'];
    }

    /** @return array<never,never> */
    public function __serialize(): array
    {
        throw new LogicException('GS1 element string native serialization is disabled.');
    }

    /** @param array<array-key,mixed> $data */
    public function __unserialize(#[SensitiveParameter] array $data): void
    {
        throw new LogicException('GS1 element string native deserialization is disabled.');
    }
}
