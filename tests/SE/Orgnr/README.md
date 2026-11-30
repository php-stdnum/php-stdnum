# Swedish organisation-number tests

Source-first tests cover the validator and its native Faker.

`build-expectations.py` constructs the fixtures without loading PHP, an existing
validator, a Faker or another stdnum implementation. Its independent contribution
table and enumeration of all ten controls are qualified against three independently constructed
numerical congruences. It covers ten control digits, every third-digit
boundary and every initial digit, four numeric edges, and 73 independently
calculated mulberry32 seeds including negative and machine-width aliases.

```sh
python3 tests/SE/Orgnr/build-expectations.py --check
php8.3 vendor/bin/pest tests/SE/Orgnr --parallel
```

The arithmetic source is Skatteverket's currently linked OCR calculator v1.0.6,
`_checkPersOrgControlDigit`, read through the organisation path in
`_getLongNumber`/`_validateLongNumber`. It is not the OCR payment-reference
checksum. PISA v2 (2020-01-15), `OrganisationsnummerTYPE`, supplies the separate
16-prefixed storage presentation. Current legal guidance and SFS 1974:174 §4
supply the ten-digit identity, third digit and final-control scope. See
[se orgnr provenance](../../../docs/reference/se.md#se-orgnr-provenance).

The unit/oracle fixtures use independently constructed synthetic values only.
Synthetic personal and coordination collision values are constructed, never real
personal data. Parsing and Faker assertions are independent: expected values are
not obtained from the validator under test. Explicit clocks are ignored, masks
redact all ten digits, and API reasons/argument redaction/RNG effects are checked.

`fetch-issued.py --out=NEW_FILE` reproduces the bounded two-page authority
self-identification acquisition used by `tests/Reality/corpora/se-orgnr-issued.json`.
It checks HTTP status, size, origin and a labelled exact identity. No generated
number is sent and no raw page or private-person record is retained. These two
public government bodies do not qualify a census of all issued organisations or
historical exceptions; that limitation remains open. They are offline specimens,
not VIES or another live-existence service. Acquisition timestamps and digests
belong to the particular response, rather than to an invented permanent state.
