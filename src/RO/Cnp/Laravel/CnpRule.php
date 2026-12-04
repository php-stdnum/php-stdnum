<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Laravel;

use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;
use Stdnum\InputRejection;
use Stdnum\Laravel\Validation\Messages;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\RO\Cnp\Exception\InvalidCnpException;
use Stdnum\Support\Clock;

/**
 * Laravel ValidationRule wrapper around `Cnp::parse` plus optional age
 * and gender constraints. Requires `illuminate/contracts` to be installed
 * (provided automatically by any Laravel app).
 */
final class CnpRule implements ValidationRule
{
    /**
     * Tags the string-rule syntax understands, and what each sets.
     *
     * `no-nif` and `allow-nif` are accepted compatibility spellings. Both
     * select the ordinary CNP scope. ANAF NIF has its own validator (ro.nif).
     */
    private const TAGS = ['adult', 'minor', 'female', 'male', 'no-nif', 'allow-nif'];

    /**
     * Build a rule from the string-rule tags, **refusing any tag it does not know**.
     *
     * An unrecognised tag is a programming error — `cnp:adlut` is a typo, not a
     * request — and silently dropping it would leave a bare CNP check that
     * validates LESS than the developer wrote. That is fail-open, in a framework
     * integration where the caller has no reason to suspect it, so it throws
     * instead.
     *
     * This is public so a developer can build the rule eagerly — in a service
     * provider, a test, a boot check — and learn about the typo then. Through
     * Laravel's string-rule syntax the rule is necessarily built inside the
     * validation closure, so the throw lands on the first request that exercises
     * the rule; that is still strictly earlier and louder than "on whichever
     * request first carries a value the weakened rule happens to accept".
     *
     * @param list<string> $tags
     *
     * @throws InvalidArgumentException on any tag outside {@see TAGS}
     */
    public static function fromTags(array $tags): self
    {
        $minAge = null;
        $maxAge = null;
        $gender = null;

        foreach ($tags as $tag) {
            $normalized = strtolower(trim($tag));
            if ($normalized === '') {
                continue;
            }
            switch ($normalized) {
                case 'adult':
                    $minAge = 18;
                    break;
                case 'minor':
                    $maxAge = 17;
                    break;
                case 'female':
                    $gender = Gender::Female;
                    break;
                case 'male':
                    $gender = Gender::Male;
                    break;
                case 'no-nif':
                case 'allow-nif':
                    break;   // Compatibility spellings have no effect on the CNP scope.
                default:
                    throw new InvalidArgumentException(sprintf(
                        'Unknown CNP validation tag "%s". Accepted tags are: %s. '
                        .'An unrecognised tag is refused rather than ignored, because ignoring it '
                        .'would silently validate less than the rule asks for.',
                        $tag,
                        implode(', ', self::TAGS),
                    ));
            }
        }

        return new self(minAge: $minAge, maxAge: $maxAge, gender: $gender);
    }

    public function __construct(
        private readonly ?int $minAge = null,
        private readonly ?int $maxAge = null,
        private readonly ?Gender $gender = null,
        private readonly ?DateTimeImmutable $now = null,
    ) {
    }

    /**
     * What this rule asks of a value, as the object of "must be": `a valid CNP`,
     * then what it must encode — `a valid CNP that encodes a female and an age of
     * at least 18`. The string rule's default message is built from it
     * ({@see CnpServiceProvider::MESSAGE}), so a tagged rule such as `cnp:adult`
     * names its constraint instead of calling a valid CNP of a minor invalid.
     */
    public function requirement(): string
    {
        $encodes = [];
        if ($this->gender !== null) {
            $encodes[] = 'a '.strtolower($this->gender->name);
        }
        $ages = [];
        if ($this->minAge !== null) {
            $ages[] = sprintf('at least %d', $this->minAge);
        }
        if ($this->maxAge !== null) {
            $ages[] = sprintf('at most %d', $this->maxAge);
        }
        if ($ages !== []) {
            $encodes[] = 'an age of '.implode(' and ', $ages);
        }

        return $encodes === [] ? 'a valid CNP' : 'a valid CNP that encodes '.implode(' and ', $encodes);
    }

    /**
     * Laravel calls this with ($attribute, $value, $fail). `$fail` is Laravel's closure,
     * bound to the rule wrapper that holds the validator and so the whole request: it is
     * marked as `$value` is (docs/development/architecture.md#privacy-and-disclosure). A wildcard attribute can include a submitted array key.
     */
    public function validate(#[\SensitiveParameter] string $attribute, #[\SensitiveParameter] mixed $value, #[\SensitiveParameter] Closure $fail): void
    {
        $message = $this->failureMessage($value);
        if ($message !== null) {
            $fail($message);
        }
    }

    /**
     * The first validation-failure message for `$value`, or `null` when it
     * passes every configured constraint. The single source of truth shared by
     * the Laravel `ValidationRule` contract ({@see validate()}) and the
     * string-rule provider ({@see CnpServiceProvider}), so neither needs to
     * drive the other through a stand-in `$fail` closure.
     */
    public function failureMessage(#[\SensitiveParameter] mixed $value): ?string
    {
        if (!is_string($value)) {
            return 'The :attribute must be a string.';
        }

        $reference = Clock::now($this->now);
        try {
            $cnp = Cnp::parse($value, $reference);
        } catch (InvalidCnpException $exception) {
            return $exception->reason === InputRejection::TooLarge
                ? Messages::text('ro.cnp', InputRejection::TooLarge->value)
                : 'The :attribute is not a valid CNP.';
        }

        if ($this->gender !== null && $cnp->gender !== $this->gender) {
            return sprintf(
                'The :attribute must encode a %s CNP.',
                strtolower($this->gender->name),
            );
        }

        if ($this->minAge !== null || $this->maxAge !== null) {
            $age = $cnp->getAgeInYears($reference);
            if ($this->minAge !== null && $age < $this->minAge) {
                return sprintf('The :attribute must encode an age of at least %d.', $this->minAge);
            }
            if ($this->maxAge !== null && $age > $this->maxAge) {
                return sprintf('The :attribute must encode an age of at most %d.', $this->maxAge);
            }
        }

        return null;
    }
}
