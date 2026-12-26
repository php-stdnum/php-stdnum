# ISIN independent expectations

`python3 tests/Global/Isin/build-expectations.py --check` reproduces the fixtures
without loading PHP or production code. It expands A10..Z35 and independently
calculates MOD10 controls, then checks full-code parity in the other direction.
It freezes 42 synthetic bodies, 10 control digits, 263 qualified prefixes and
413 other letter pairs, plus 2,008 Faker seeds and two numeric-domain endpoints.

The separately marked Deutsche Boerse control illustrations have exact source
URLs in the native fixture. All other formation vectors are constructed; they
claim no instrument assignment, status or current national allocation rights.
Issued instrument observations belong in the separate reality corpus.

Faker expectations describe the library's local DE000+numeric WKN-shaped subset:
one inclusive 0..999999 mulberry32 draw, six padded characters, international
control. No generated value is queried. Prefix periods, national-control scope
and evidence limits are recorded in [International Securities Identification Number](../../../docs/reference/banking-and-securities.md#global-isin-provenance).
