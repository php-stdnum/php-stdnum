# Independent Brazilian CNPJ expectations

Sources and limits are in [br cnpj provenance](../../../docs/reference/br.md#br-cnpj-provenance).
The RFB/SERPRO technical construction `12.ABC.345/01DE-35` and the
RFB FAQ numeric illustration `12.345.678/0001-95` are official illustrations.
`00.000.000/E08G-12` is the single minimal issued specimen RFB expressly
published in its 31 July 2026 announcement. No registration request or company
dataset is used. Every other body and seed is synthetic, with no claim about
assignment, nonassignment, uniqueness, a company or establishment authority.

`build-expectations.py` imports no PHP or comparison oracle. It independently
selects each control by a full-code congruence, covers all 121 paired MOD11
remainders, every A-Z/digit body position, significant zeros, repeated nonzero
bodies and all-zero boundaries. `TestVectors::hasControls` separately maps a
literal character alphabet to its RFB values and checks two whole-code equations.
The independent builder freezes 140 numeric/alphanumeric Faker expectations using
unsigned 32-bit PRNG arithmetic.

Numeric generation uses twelve decimal draws; its otherwise impossible all-zero
body is mapped to `000000000001`. Alphanumeric generation uses a first uppercase
letter and eleven base36 draws. This is an explicit synthetic subset of the
published structural domain, not an issuer allocation model or a uniform sample
of all possible CNPJs. Both then calculate the official decimal controls.

Reproduce with `python3 tests/BR/Cnpj/build-expectations.py --check` and
`php vendor/bin/pest tests/BR/Cnpj --parallel`.
The parser accepts compact and exact printed forms with six ASCII boundary
whitespace characters as library tolerance. Lowercase, alternate punctuation,
Unicode letters/digits and alphanumeric controls are rejected.
