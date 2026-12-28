# ORCID structural expectations

`build-expectations.py` independently constructs the numeric fixtures from the
[official ORCID structure page](https://support.orcid.org/hc/en-us/articles/360006897674-Structure-of-the-ORCID-Identifier)
and compares its unreduced recurrence with weighted completion from the public
ISO 27729:2024 Annex A. It imports no validator or third-party implementation.
Run `python3 tests/Global/Orcid/build-expectations.py --check` to verify bytes.

Three ORCID-published identifier illustrations are format/control examples,
never authenticated-person observations. All other numbers are independently
constructed local test strings. No account, profile, existence lookup or personal
issued corpus is created. The source's typical ranges are descriptive; boundary
tests deliberately include broader checksum-correct values.

The Faker fixture covers seeds 0..1999 plus eight signed/extreme/uint32 cases,
with exactly seven independently calculated PRNG words after fixed 00000002.
That subset is library sampling inside a documented typical block, not permission
to allocate identifiers, a reserved test block or an assignment/status guarantee.
