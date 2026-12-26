# Independent FIGI expectations

`build-expectations.py` derives fixtures from OMG FIGI 1.3 §6.1.2 and published
OpenFIGI FAQ/allocation examples. Literal single/doubled decimal-digit-sum tables
and enumeration of all ten final digits form a whole-code congruence oracle. It
never imports PHP, a stdnum library, a security dataset or production Faker code.
The two OMG worked totals 40/80 and three current BB/KK examples qualify the oracle.

The bounded population covers 248 body-position/character rows, all 434 available
provider prefixes, seven forbidden prefixes, every control digit and four edges.
Fifty-six independently computed Mulberry32 seed rows cover the fixed BBG/eight-draw
generation subset and signed/uint32 boundaries. Neither fixtures nor generation
claim assignment, instrument existence, reservation, uniqueness or nonassignment.

Regenerate with `python3 tests/Global/Figi/build-expectations.py`; `--check`
verifies the committed bytes. Run with
Pest's existing `--parallel` runner. Source provenance,
rights and public-specimen limitations live in
[global figi provenance](../../../docs/reference/banking-and-securities.md#global-figi-provenance).
